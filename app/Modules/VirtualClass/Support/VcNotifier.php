<?php

namespace App\Modules\VirtualClass\Support;

use App\Modules\Comms\Models\Broadcast;
use App\Modules\Comms\Support\Dispatcher;
use App\Modules\VirtualClass\Models\Session;
use App\Support\Jalali;
use Carbon\Carbon;

/** ارسال لینک/یادآوری کلاس مجازی از طریق ماژول ارتباطات (درون‌برنامه + پیامک با رعایت ساعات مجاز) */
final class VcNotifier
{
    public static function announce(Session $s, string $lead = 'کلاس آنلاین'): int
    {
        $when = Jalali::format(Carbon::parse($s->starts_at)).' ساعت '.Carbon::parse($s->starts_at)->format('H:i');
        $link = $s->provider === 'external' && $s->external_url ? ' لینک ورود: '.$s->external_url : '';
        $app = config('vc.frontend_url') ? ' ورود از سامانه: '.rtrim(config('vc.frontend_url'), '/').'/vc/'.$s->id : ' از منوی «کلاس آنلاین» وارد شوید.';

        $b = new Broadcast();
        $b->fill([
            'kind' => 'message', 'category' => 'schedule', 'title' => "{$lead}: {$s->title}",
            'body' => "{$lead} «{$s->title}» در {$when} برگزار می‌شود.{$app}{$link}",
            'audience' => ['type' => 'classroom', 'classroom_id' => (int) $s->classroom_id, 'who' => ['students']],
            'channels' => ['inapp', 'sms'], 'status' => 'draft',
        ]);
        $b->school_id = $s->school_id;
        $b->created_by = $s->created_by;
        $b->save();

        return Dispatcher::send($b);
    }

    /** نشانی ورود Jitsi برای نمایش در قاب، با نام کاربر و حالت کم‌حجم اینترنت */
    public static function jitsiUrl(Session $s, string $displayName): array
    {
        $domain = config('vc.jitsi_domain');
        $base = "https://{$domain}/sch-{$s->room_key}";
        $params = 'config.prejoinPageEnabled=false&config.disableDeepLinking=true&userInfo.displayName='.rawurlencode(json_encode($displayName, JSON_UNESCAPED_UNICODE));

        return [
            'url' => $base.'#'.$params,
            // اینترنت ضعیف: فقط صدا و کمینه ویدئوی دیگران
            'url_low' => $base.'#'.$params.'&config.startAudioOnly=true&config.channelLastN=2&config.resolution=240',
        ];
    }
}
