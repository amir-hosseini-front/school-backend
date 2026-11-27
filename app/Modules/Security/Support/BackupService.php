<?php

namespace App\Modules\Security\Support;

use App\Modules\Security\Models\SecurityBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * پشتیبان منطقی کل پایگاه‌داده (MySQL/MariaDB و SQLite) بدون نیاز به ابزار خارجی.
 * فایل: دستورهای SQL تک‌خطی ← gzip ← رمزنگاری AES-256-GCM با کلید برگرفته از APP_KEY (پسوند .ssb).
 * هشدار: بدون APP_KEY همان نصب، پشتیبان قابل بازیابی نیست؛ APP_KEY را جدا از پشتیبان‌ها نگه دارید.
 */
final class BackupService
{
    private const MAGIC = 'SSB1';

    private static function disk()
    {
        return Storage::disk((string) config('security.backup.disk', 'local'));
    }

    private static function key(): string
    {
        return hash('sha256', 'security-backup|'.config('app.key'), true);
    }

    public static function fullPath(SecurityBackup $b): string
    {
        return self::disk()->path($b->path);
    }

    // ---------- ساخت پشتیبان ----------

    public static function create(string $kind = 'manual', ?int $userId = null): SecurityBackup
    {
        @set_time_limit(0);
        $driver = DB::getDriverName();
        abort_unless(in_array($driver, ['mysql', 'mariadb', 'sqlite'], true), 422, 'پشتیبان‌گیری درون‌برنامه‌ای فقط برای MySQL/MariaDB و SQLite پشتیبانی می‌شود.');
        abort_unless(extension_loaded('openssl') && extension_loaded('zlib'), 500, 'افزونه‌های PHP «openssl» و «zlib» لازم است.');

        $name = 'backup-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(4)).'.ssb';
        $rel = trim((string) config('security.backup.dir'), '/').'/'.$name;
        self::disk()->makeDirectory(dirname($rel));
        $full = self::disk()->path($rel);
        $tmp = tempnam(sys_get_temp_dir(), 'ssb');

        try {
            [$tables, $rows] = self::dump($tmp, $driver);
            self::encryptFile($tmp, $full);

            $rec = SecurityBackup::create([
                'name' => $name, 'path' => $rel, 'kind' => $kind, 'status' => 'ok', 'size' => filesize($full), 'sha256' => hash_file('sha256', $full),
                'tables_count' => $tables, 'rows_count' => $rows, 'driver' => $driver, 'created_by' => $userId,
            ]);
            SecLog::event('backup.created', 'info', ['kind' => $kind, 'size' => $rec->size], $userId, null, 'backup', $rec->id);
            self::prune();

            return $rec;
        } catch (\Throwable $e) {
            report($e);
            @unlink($full);
            $rec = SecurityBackup::create(['name' => $name, 'path' => $rel, 'kind' => $kind, 'status' => 'failed', 'driver' => $driver, 'error' => mb_substr($e->getMessage(), 0, 290), 'created_by' => $userId]);
            SecLog::event('backup.failed', 'critical', ['error' => $rec->error], $userId, null, 'backup', $rec->id);

            return $rec;
        } finally {
            @unlink($tmp);
        }
    }

    /** @return array{0:int,1:int} تعداد جدول و ردیف */
    private static function dump(string $tmp, string $driver): array
    {
        $gz = gzopen($tmp, 'wb6');
        $pdo = DB::getPdo();
        $sqlite = $driver === 'sqlite';
        $w = fn (string $s) => gzwrite($gz, $s."\n");
        $exclude = (array) config('security.backup.exclude_tables');
        $per = max(1, (int) config('security.backup.rows_per_insert', 200));

        $w('-- SSB v1 '.now()->toDateTimeString().' driver='.$driver);
        if ($sqlite) {
            $w('PRAGMA foreign_keys=OFF;');
        } else {
            $w('SET FOREIGN_KEY_CHECKS=0;');
            $w('SET NAMES utf8mb4;');
            $w("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';");
        }

        $tables = 0;
        $total = 0;
        foreach (self::tables($sqlite) as $t) {
            if (in_array($t, $exclude, true)) {
                continue;
            }
            $tables++;
            $w('DROP TABLE IF EXISTS `'.$t.'`;');
            foreach (self::createStatements($t, $sqlite) as $stmt) {
                $w($stmt);
            }

            $cols = Schema::getColumnListing($t);
            if (! $cols) {
                continue;
            }
            $colSql = '`'.implode('`,`', $cols).'`';
            for ($off = 0;; $off += 2000) {
                $batch = DB::table($t)->orderByRaw('1')->offset($off)->limit(2000)->get();
                if ($batch->isEmpty()) {
                    break;
                }
                foreach ($batch->chunk($per) as $chunk) {
                    $vals = [];
                    foreach ($chunk as $row) {
                        $r = (array) $row;
                        $vals[] = '('.implode(',', array_map(fn ($c) => self::quote($pdo, $r[$c] ?? null, $sqlite), $cols)).')';
                    }
                    $w('INSERT INTO `'.$t.'` ('.$colSql.') VALUES '.implode(',', $vals).';');
                }
                $total += $batch->count();
                if ($batch->count() < 2000) {
                    break;
                }
            }
        }

        $w($sqlite ? 'PRAGMA foreign_keys=ON;' : 'SET FOREIGN_KEY_CHECKS=1;');
        gzclose($gz);

        return [$tables, $total];
    }

    private static function tables(bool $sqlite): array
    {
        if ($sqlite) {
            return array_map(fn ($r) => $r->name, DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"));
        }

        return array_map(fn ($r) => (string) array_values((array) $r)[0], DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
    }

    /** @return string[] دستورهای تک‌خطی ساخت جدول (و ایندکس‌ها در SQLite) */
    private static function createStatements(string $t, bool $sqlite): array
    {
        $one = fn (string $s) => rtrim(preg_replace('/\s*\n\s*/', ' ', $s), "; \t").';';
        if ($sqlite) {
            $out = [$one((string) DB::selectOne("SELECT sql FROM sqlite_master WHERE type='table' AND name = ?", [$t])->sql)];
            foreach (DB::select("SELECT sql FROM sqlite_master WHERE type='index' AND tbl_name = ? AND sql IS NOT NULL", [$t]) as $i) {
                $out[] = $one((string) $i->sql);
            }

            return $out;
        }

        $row = array_values((array) DB::selectOne('SHOW CREATE TABLE `'.$t.'`'));

        return [$one((string) $row[1])];
    }

    private static function quote(\PDO $pdo, mixed $v, bool $sqlite): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        $v = (string) $v;
        if ($v === '') {
            return "''";
        }
        $utf8 = mb_check_encoding($v, 'UTF-8');
        if ($sqlite) {
            return ($utf8 && ! preg_match('/[\r\n\0]/', $v)) ? $pdo->quote($v) : "CAST(X'".bin2hex($v)."' AS TEXT)";
        }
        if (! $utf8) {
            return '0x'.bin2hex($v);
        }
        $q = $pdo->quote($v);

        return preg_match('/[\r\n]/', $q) ? 'CONVERT(0x'.bin2hex($v).' USING utf8mb4)' : $q;
    }

    // ---------- رمزنگاری (AES-256-GCM، قطعه‌های ۱ مگابایتی) ----------

    private static function readFull($h, int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $r = fread($h, $n - strlen($buf));
            if ($r === false || $r === '') {
                break;
            }
            $buf .= $r;
        }

        return $buf;
    }

    private static function encryptFile(string $src, string $dst): void
    {
        $in = fopen($src, 'rb');
        $out = fopen($dst, 'wb');
        fwrite($out, self::MAGIC);
        while (($chunk = self::readFull($in, 1048576)) !== '') {
            $iv = random_bytes(12);
            $ct = openssl_encrypt($chunk, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
            if ($ct === false) {
                throw new \RuntimeException('رمزنگاری پشتیبان ناموفق بود.');
            }
            fwrite($out, pack('N', strlen($ct)).$iv.$tag.$ct);
        }
        fclose($in);
        fclose($out);
    }

    private static function decryptFile(string $src, string $dst): void
    {
        $in = fopen($src, 'rb');
        if (self::readFull($in, 4) !== self::MAGIC) {
            throw new \RuntimeException('فایل پشتیبان معتبر نیست.');
        }
        $out = fopen($dst, 'wb');
        while (strlen($h = self::readFull($in, 4)) === 4) {
            $len = unpack('N', $h)[1];
            $iv = self::readFull($in, 12);
            $tag = self::readFull($in, 16);
            $ct = self::readFull($in, $len);
            $pt = openssl_decrypt($ct, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
            if ($pt === false) {
                throw new \RuntimeException('پشتیبان خراب است یا با APP_KEY دیگری ساخته شده است.');
            }
            fwrite($out, $pt);
        }
        fclose($in);
        fclose($out);
    }

    // ---------- بازیابی ----------

    /** ابتدا از وضعیت فعلی یک پشتیبان «pre_restore» می‌گیرد؛ سپس جدول‌ها را با نسخهٔ پشتیبان جایگزین می‌کند. */
    public static function restore(SecurityBackup $b, ?int $userId = null): SecurityBackup
    {
        @set_time_limit(0);
        abort_unless($b->status === 'ok' && is_file(self::fullPath($b)), 422, 'فایل این پشتیبان موجود نیست.');
        abort_unless(hash_file('sha256', self::fullPath($b)) === $b->sha256, 422, 'یکپارچگی فایل پشتیبان تأیید نشد (فایل تغییر کرده است).');

        $pre = self::create('pre_restore', $userId);
        abort_unless($pre->status === 'ok', 500, 'ساخت پشتیبان ایمنی پیش از بازیابی ناموفق بود؛ بازیابی انجام نشد.');

        $tmp = tempnam(sys_get_temp_dir(), 'ssr');
        $n = 0;
        try {
            self::decryptFile(self::fullPath($b), $tmp);
            $gz = gzopen($tmp, 'rb');
            while (($line = gzgets($gz)) !== false) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '--')) {
                    continue;
                }
                DB::unprepared($line);
                $n++;
            }
            gzclose($gz);
        } catch (\Throwable $e) {
            SecLog::event('backup.restore_failed', 'critical', ['backup' => $b->id, 'statement' => $n, 'error' => mb_substr($e->getMessage(), 0, 200)], $userId);
            throw new \RuntimeException('بازیابی در دستور '.$n.' متوقف شد ('.$e->getMessage().'). پایگاه‌داده ممکن است نیمه‌بازیابی باشد؛ پشتیبان ایمنی شمارهٔ '.$pre->id.' را بازیابی کنید.');
        } finally {
            @unlink($tmp);
        }

        $b->forceFill(['restored_at' => now()])->save();
        \Illuminate\Support\Facades\Cache::flush();
        Catalog::forgetCache();
        SecLog::event('backup.restored', 'critical', ['backup' => $b->id, 'statements' => $n, 'safety_backup' => $pre->id], $userId, null, 'backup', $b->id);

        return $pre;
    }

    // ---------- پاک‌سازی ----------

    public static function delete(SecurityBackup $b): void
    {
        if ($b->path) {
            self::disk()->delete($b->path);
        }
        $b->delete();
    }

    /** فقط پشتیبان‌های خودکار از حد نگهداری بیشتر پاک می‌شوند */
    public static function prune(): int
    {
        $keep = max(1, (int) Settings::global()['backup']['keep']);
        $old = SecurityBackup::query()->where('kind', 'auto')->where('status', 'ok')->orderByDesc('id')->skip($keep)->take(500)->get();
        foreach ($old as $b) {
            self::delete($b);
        }

        return $old->count();
    }
}
