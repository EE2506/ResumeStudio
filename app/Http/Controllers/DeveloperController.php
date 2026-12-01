<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DeveloperAccess;
use App\Support\WorkspaceAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DeveloperController extends Controller
{
    public function show(Request $request): Response
    {
        $this->authorizeConsole($request);
        $input = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $search = $input['search'] ?? '';
        $members = User::query()->where('role', 'member');
        $activePlus = DB::table('user_memberships')->join('users', 'users.id', '=', 'user_memberships.user_id')
            ->where('users.role', 'member')->where('plan', 'plus')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
        $types = DB::table('documents')->whereNull('deleted_at')->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');
        $pdfEvents = DB::table('audit_logs')->whereIn('event', ['document.pdf_requested', 'document.pdf_generated', 'document.pdf_failed'])
            ->selectRaw('event, count(*) as total')->groupBy('event')->pluck('total', 'event');

        $users = (clone $members)->leftJoin('user_memberships', 'user_memberships.user_id', '=', 'users.id')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('users.name', 'like', "%{$search}%")->orWhere('users.email', 'like', "%{$search}%")))
            ->orderByDesc('users.created_at')->orderBy('users.id')->paginate(20, [
                'users.id', 'users.name', 'users.email', 'users.suspended_at', 'users.created_at', 'user_memberships.plan', 'user_memberships.expires_at',
            ])->appends($search === '' ? [] : ['search' => $search]);

        Inertia::encryptHistory();

        return Inertia::render('developer/Console', [
            'users' => $users->through(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'suspended' => $user->suspended_at !== null,
                'joined' => $user->created_at?->toDateString(),
                'plus' => $user->getAttribute('plan') === 'plus' && (! $user->getAttribute('expires_at') || Carbon::parse($user->getAttribute('expires_at'))->isFuture()),
                'expires' => $user->getAttribute('expires_at') ? Carbon::parse($user->getAttribute('expires_at'))->setTimezone('Asia/Manila')->toDateString() : null,
            ]),
            'search' => $search,
            'stats' => [
                'Registered members' => $members->count(),
                'Active Plus memberships' => $activePlus,
                'New members in 7 days' => (clone $members)->where('created_at', '>=', now()->subDays(7))->count(),
                'Active authenticated sessions' => DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)->count(),
                'Résumés' => (int) ($types['resume'] ?? 0), 'CVs' => (int) ($types['cv'] ?? 0),
                'PDF requests' => (int) ($pdfEvents['document.pdf_requested'] ?? 0),
                'PDFs generated' => (int) ($pdfEvents['document.pdf_generated'] ?? 0),
                'PDF errors' => (int) ($pdfEvents['document.pdf_failed'] ?? 0),
                'Published documents' => DB::table('document_shares')->count(),
            ],
        ]);
    }

    public function membership(Request $request, User $member): RedirectResponse
    {
        $this->authorizeConsole($request);
        if ($confirmation = $this->requireRecentAuthentication($request, 'developer.show')) {
            return $confirmation;
        }
        $input = $request->validate([
            'plan' => ['required', Rule::in(['normal', 'plus'])],
            'expires' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Manila')->toDateString()],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        DB::transaction(function () use ($request, $member, $input): void {
            $this->lockMember($member);
            $plus = $input['plan'] === 'plus';
            DB::table('user_memberships')->updateOrInsert(['user_id' => $member->id], [
                'plan' => $input['plan'], 'assigned_at' => now(),
                'expires_at' => $plus && isset($input['expires']) ? Carbon::parse($input['expires'], 'Asia/Manila')->endOfDay()->utc() : null,
            ]);
            $this->audit($request, $member, $plus ? 'membership.plus_granted' : 'membership.plus_revoked');
        }, attempts: 3);

        return $this->returnToConsole($input['search'] ?? null, 'Membership updated.');
    }

    public function account(Request $request, User $member): RedirectResponse
    {
        $this->authorizeConsole($request);
        if ($confirmation = $this->requireRecentAuthentication($request, 'developer.show')) {
            return $confirmation;
        }
        $input = $request->validate(['status' => ['required', Rule::in(['suspended', 'active'])], 'search' => ['nullable', 'string', 'max:120']]);
        DB::transaction(function () use ($request, $member, $input): void {
            $selected = $this->lockMember($member);
            $suspend = $input['status'] === 'suspended';
            if ($suspend === ($selected->suspended_at !== null)) {
                return;
            }
            $selected->forceFill(['suspended_at' => $suspend ? now() : null, 'remember_token' => null])->save();
            if ($suspend) {
                DB::table('sessions')->where('user_id', $selected->id)->delete();
                DB::table('password_reset_tokens')->where('email', $selected->email)->delete();
            }
            $this->audit($request, $selected, $suspend ? 'user.suspended' : 'user.restored');
        }, attempts: 3);

        return $this->returnToConsole($input['search'] ?? null, 'Account status updated.');
    }

    public function mode(Request $request): RedirectResponse
    {
        abort_unless(WorkspaceAvailability::enabled() && DeveloperAccess::hasSession($request->user(), $request), 404);
        $input = $request->validate(['mode' => ['required', Rule::in(['normal', 'plus', 'developer'])]]);
        if ($input['mode'] === 'developer' && ($confirmation = $this->requireRecentAuthentication($request, 'dashboard'))) {
            return $confirmation;
        }
        $this->audit($request, $request->user(), 'developer.mode_'.$input['mode']);
        $request->session()->put(DeveloperAccess::MODE_SESSION, $input['mode']);
        Inertia::clearHistory();

        return to_route($input['mode'] === 'developer' ? 'developer.show' : 'dashboard', status: 303);
    }

    private function authorizeConsole(Request $request): void
    {
        abort_unless(WorkspaceAvailability::enabled() && DeveloperAccess::canAccess($request->user(), $request), 404);
    }

    private function lockMember(User $member): User
    {
        return User::query()->where('role', 'member')->whereKey($member->id)->lockForUpdate()->firstOrFail();
    }

    private function audit(Request $request, User $target, string $event): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()->id, 'event' => $event,
            'target_type' => 'user', 'target_id' => $target->id, 'created_at' => now(),
        ]);
    }

    private function requireRecentAuthentication(Request $request, string $returnRoute): ?RedirectResponse
    {
        if ((int) $request->session()->get('auth.password_confirmed_at', 0) >= now()->subMinutes(10)->timestamp) {
            return null;
        }
        abort_if($request->expectsJson(), 423, 'Password confirmation required.');
        $response = redirect()->guest(route('password.confirm'));
        redirect()->setIntendedUrl(route($returnRoute));

        return $response;
    }

    private function returnToConsole(?string $search, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('developer.show', array_filter(['search' => $search]), 303);
    }
}
