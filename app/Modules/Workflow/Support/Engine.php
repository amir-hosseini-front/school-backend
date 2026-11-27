<?php

namespace App\Modules\Workflow\Support;

use App\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffLeave;
use App\Modules\Workflow\Models\Form;
use App\Modules\Workflow\Models\Step;
use App\Modules\Workflow\Models\Submission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** موتور گردش کار: ثبت درخواست، پیمایش مراحل، تأیید/رد، اثر جانبی «مرخصی» */
final class Engine
{
    public static function validateData(Form $form, array $data): array
    {
        $rules = [];
        $names = [];
        foreach ($form->fields as $f) {
            $k = 'data.'.$f['key'];
            $r = ! empty($f['required']) ? ['required'] : ['nullable'];
            $r[] = match ($f['type'] ?? 'text') {
                'number' => 'numeric', 'date' => 'date', 'checkbox' => 'boolean', 'select' => 'in:'.implode(',', array_map(fn ($o) => str_replace(',', ' ', (string) $o), (array) ($f['options'] ?? []))), default => 'string|max:5000',
            };
            $rules[$k] = $r;
            $names[$k] = $f['label'] ?? $f['key'];
        }
        $v = Validator::make(['data' => $data], $rules, [], $names)->validate();

        return array_intersect_key($v['data'] ?? [], array_flip(array_column($form->fields, 'key')));
    }

    private static function eligible(array $stepDef, User $u): bool
    {
        return ($stepDef['approver_type'] ?? '') === 'user' ? (int) ($stepDef['approver'] ?? 0) === $u->id : $u->hasRole((string) ($stepDef['approver'] ?? '__none__'));
    }

    public static function start(Form $form, array $data, User $user, ?string $title = null): Submission
    {
        abort_unless($form->is_active, 422, 'این فرم فعال نیست.');
        abort_unless($form->flow && $form->flow->is_active && $form->flow->steps, 422, 'برای این فرم فرآیند تأیید تعریف نشده است.');
        $clean = self::validateData($form, $data);

        return DB::transaction(function () use ($form, $clean, $user, $title) {
            $number = 'WF-'.now()->format('Y').'-'.str_pad((string) (Submission::whereYear('created_at', now()->year)->count() + 1), 4, '0', STR_PAD_LEFT);
            $s = Submission::create([
                'number' => $number, 'form_id' => $form->id, 'title' => $title ?: $form->title, 'data' => $clean, 'form_snapshot' => ['title' => $form->title, 'kind' => $form->kind, 'fields' => $form->fields],
                'status' => 'pending', 'current_seq' => 1, 'requested_by' => $user->id,
            ]);
            foreach (array_values($form->flow->steps) as $i => $def) {
                $skip = self::eligible($def, $user); // درخواست‌دهنده نمی‌تواند خودش را تأیید کند؛ آن مرحله رد می‌شود
                Step::create([
                    'submission_id' => $s->id, 'seq' => $i + 1, 'title' => $def['title'] ?? 'مرحله '.($i + 1), 'approver_type' => $def['approver_type'] ?? 'role',
                    'approver_role' => ($def['approver_type'] ?? 'role') === 'role' ? ($def['approver'] ?? null) : null,
                    'approver_user_id' => ($def['approver_type'] ?? '') === 'user' ? (int) $def['approver'] : null,
                    'status' => $skip ? 'skipped' : 'pending', 'note' => $skip ? 'تأییدکننده همان درخواست‌دهنده است' : null,
                ]);
            }
            History::log('submitted', 'submission', $s->id, $s->title, $s->school_id);
            self::advance($s->fresh('steps'));

            return $s->fresh(['steps', 'form:id,title,kind', 'requester:id,name']);
        });
    }

    /** به اولین مرحلهٔ در انتظار می‌رود؛ اگر نبود درخواست تأیید می‌شود */
    private static function advance(Submission $s): void
    {
        $next = $s->steps->where('status', 'pending')->sortBy('seq')->first();
        if ($next) {
            $s->update(['current_seq' => $next->seq]);
            self::notifyApprovers($s, $next);

            return;
        }
        $s->update(['status' => 'approved', 'completed_at' => now()]);
        History::log('approved', 'submission', $s->id, $s->title, $s->school_id);
        self::onApproved($s);
        WorkflowNotifier::users($s->school_id, [$s->requested_by], 'درخواست شما تأیید شد', $s->title, '/workflow/requests');
    }

    private static function notifyApprovers(Submission $s, Step $step): void
    {
        $ids = [];
        try {
            $ids = $step->approver_type === 'user'
                ? array_filter([$step->approver_user_id])
                : User::query()->where('school_id', $s->school_id)->where('is_active', true)->where('id', '<>', $s->requested_by)->role((string) $step->approver_role)->pluck('id')->all();
        } catch (\Throwable) {
            // نقش وجود ندارد: اعلانی ارسال نمی‌شود
        }
        WorkflowNotifier::users($s->school_id, array_values($ids), 'درخواست جدید در کارتابل شما', $s->title.' — '.$step->title, '/workflow/requests');
    }

    public static function canAct(Submission $s, Step $step, User $u): bool
    {
        return $s->status === 'pending' && $step->status === 'pending' && $step->seq === $s->current_seq && $s->requested_by !== $u->id
            && ($step->approver_type === 'user' ? $step->approver_user_id === $u->id : $u->hasRole((string) $step->approver_role));
    }

    public static function decide(Submission $s, Step $step, User $u, string $decision, ?string $password, ?string $note): Submission
    {
        abort_unless(self::canAct($s, $step, $u), 403, 'این مرحله در کارتابل شما نیست.');
        if ($decision === 'approved') {
            Signature::confirm($u, $password);
        } else {
            abort_if(! $note || mb_strlen(trim($note)) < 3, 422, 'برای رد، دلیل را بنویسید.');
        }

        return DB::transaction(function () use ($s, $step, $u, $decision, $note) {
            $now = now();
            $hash = Signature::make((string) $s->id, (string) $step->seq, (string) $u->id, $decision, $now->toIso8601String(), hash('sha256', json_encode($s->data)));
            $step->update(['status' => $decision, 'decided_by' => $u->id, 'decided_at' => $now, 'note' => $note, 'signature' => $hash]);
            History::log($decision, 'submission', $s->id, $step->title.($note ? ' — '.$note : ''), $s->school_id);

            if ($decision === 'rejected') {
                Step::where('submission_id', $s->id)->where('status', 'pending')->update(['status' => 'skipped', 'note' => 'به‌دلیل رد مرحلهٔ قبل']);
                $s->update(['status' => 'rejected', 'completed_at' => $now]);
                WorkflowNotifier::users($s->school_id, [$s->requested_by], 'درخواست شما رد شد', $s->title.($note ? ': '.$note : ''), '/workflow/requests');
            } else {
                self::advance($s->fresh('steps'));
            }

            return $s->fresh(['steps.decider:id,name', 'form:id,title,kind', 'requester:id,name']);
        });
    }

    public static function cancel(Submission $s, User $u): void
    {
        abort_unless($s->requested_by === $u->id || $u->can('workflow.manage'), 403);
        abort_unless($s->status === 'pending', 422, 'فقط درخواست در انتظار قابل لغو است.');
        Step::where('submission_id', $s->id)->where('status', 'pending')->update(['status' => 'skipped', 'note' => 'لغو شد']);
        $s->update(['status' => 'cancelled', 'completed_at' => now()]);
        History::log('cancelled', 'submission', $s->id, $s->title, $s->school_id);
    }

    /** اثر جانبی: فرم نوع «مرخصی» پس از تأیید نهایی، مرخصی کارمند را ثبت می‌کند */
    private static function onApproved(Submission $s): void
    {
        $kind = $s->form_snapshot['kind'] ?? 'general';
        if ($kind !== 'leave' || ! class_exists(StaffLeave::class)) {
            return;
        }
        $staff = Staff::where('user_id', $s->requested_by)->first();
        $d = $s->data;
        if (! $staff || empty($d['starts_on']) || empty($d['ends_on'])) {
            return;
        }
        $last = Step::where('submission_id', $s->id)->where('status', 'approved')->orderByDesc('seq')->first();
        (new StaffLeave)->forceFill([
            'staff_id' => $staff->id, 'type' => in_array($d['leave_type'] ?? '', StaffLeave::TYPES, true) ? $d['leave_type'] : 'annual',
            'starts_on' => $d['starts_on'], 'ends_on' => $d['ends_on'], 'reason' => $d['reason'] ?? null, 'status' => 'approved',
            'decided_by' => $last?->decided_by, 'decided_at' => now(), 'decision_note' => 'از طریق گردش کار '.$s->number,
        ])->save();
    }
}
