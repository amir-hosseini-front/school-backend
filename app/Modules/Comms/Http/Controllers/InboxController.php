<?php

namespace App\Modules\Comms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comms\Models\Delivery;
use App\Modules\Comms\Models\Meeting;
use App\Modules\Comms\Models\Survey;
use App\Modules\Comms\Models\Thread;
use App\Modules\Comms\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** صندوق پیام کاربر: اطلاعیه‌های درون‌برنامه، تأیید دریافت و شمارنده‌ها */
class InboxController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Delivery::where('user_id', Auth::id())->where('channel', 'inapp')->where('status', 'sent')->with('broadcast:id,kind,category,requires_ack,created_by,sent_at');

        if ($request->boolean('unread')) {
            $q->whereNull('read_at');
        }
        if ($request->boolean('needs_ack')) {
            $q->whereNull('acked_at')->whereHas('broadcast', fn ($b) => $b->where('requires_ack', true));
        }
        if ($request->filled('category')) {
            $q->whereHas('broadcast', fn ($b) => $b->where('category', $request->query('category')));
        }
        if ($request->filled('kind')) {
            $q->whereHas('broadcast', fn ($b) => $b->where('kind', $request->query('kind')));
        }
        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%';
            $q->where(fn ($w) => $w->where('title', 'like', $term)->orWhere('body', 'like', $term));
        }

        $page = $q->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $page->getCollection()->transform(fn (Delivery $d) => [
            'id' => $d->id, 'title' => $d->title, 'body' => $d->body, 'created_at' => $d->created_at,
            'kind' => $d->broadcast?->kind, 'category' => $d->broadcast?->category, 'requires_ack' => (bool) $d->broadcast?->requires_ack,
            'read_at' => $d->read_at, 'acked_at' => $d->acked_at,
        ]);

        return response()->json($page);
    }

    public function summary(): JsonResponse
    {
        $uid = Auth::id();

        $unreadThreads = (int) DB::table('comm_thread_users as tu')
            ->join('comm_threads as t', 't.id', '=', 'tu.thread_id')
            ->where('tu.user_id', $uid)
            ->whereExists(fn ($w) => $w->select(DB::raw(1))->from('comm_messages as m')->whereColumn('m.thread_id', 'tu.thread_id')->where('m.user_id', '!=', $uid)
                ->where(fn ($x) => $x->whereNull('tu.last_read_at')->orWhereColumn('m.created_at', '>', 'tu.last_read_at')))
            ->count();

        return response()->json([
            'unread_broadcasts' => Delivery::where('user_id', $uid)->where('channel', 'inapp')->where('status', 'sent')->whereNull('read_at')->count(),
            'needs_ack' => Delivery::where('user_id', $uid)->where('channel', 'inapp')->where('status', 'sent')->whereNull('acked_at')
                ->whereHas('broadcast', fn ($b) => $b->where('requires_ack', true))->count(),
            'unread_threads' => $unreadThreads,
            'open_tickets' => Ticket::where('created_by', $uid)->where('status', '!=', 'closed')->count(),
            'open_surveys' => Survey::where('status', 'open')->whereIn('id', DB::table('comm_survey_targets')->where('user_id', $uid)->select('survey_id'))
                ->whereNotIn('id', DB::table('comm_survey_responses')->where('user_id', $uid)->select('survey_id'))->count(),
        ]);
    }

    public function read(int $id): JsonResponse
    {
        $d = Delivery::where('user_id', Auth::id())->where('channel', 'inapp')->findOrFail($id);
        if (! $d->read_at) {
            $d->forceFill(['read_at' => now()])->save();
        }

        return response()->json(['read_at' => $d->read_at]);
    }

    public function ack(int $id): JsonResponse
    {
        $d = Delivery::where('user_id', Auth::id())->where('channel', 'inapp')->with('broadcast')->findOrFail($id);
        abort_unless($d->broadcast?->requires_ack, 422, 'این پیام نیاز به تأیید دریافت ندارد.');
        $d->forceFill(['read_at' => $d->read_at ?? now(), 'acked_at' => $d->acked_at ?? now()])->save();

        return response()->json(['acked_at' => $d->acked_at]);
    }
}
