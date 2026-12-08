<?php

namespace App\Http\Controllers;

use App\Analytics\Monitor;
use App\Models\Alert;
use App\Models\User;
use App\Services\AlertChannels;
use App\Services\Audit;
use App\Services\NotificationHistory;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Open alerts, their history, acknowledging, and the thresholds. */
final class AdminAlertCenterController
{
    public function index(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $status = in_array($request->query('status'), ['open', 'acknowledged', 'resolved'], true) ? (string) $request->query('status') : null;
        $severity = in_array($request->query('severity'), Alert::SEVERITIES, true) ? (string) $request->query('severity') : null;
        $layout = StudioLayout::for($admin, 'alert-center');
        $layout['urls'] += [
            'alertCenter' => route('filament.admin.studio.alert-center'),
            'notificationMail' => AdminRole::can($admin, Permission::MAIL) ? route('filament.admin.studio.mail-log') : null,
            'rules' => AdminRole::can($admin, Permission::SETTINGS) ? route('filament.admin.studio.alert-center.rules') : null,
            'alertSettings' => AdminRole::can($admin, Permission::SETTINGS) && Route::has('filament.admin.studio.alerts') ? route('filament.admin.studio.alerts') : null,
            'workflows' => AdminRole::can($admin, Permission::AUTOMATION) ? route('filament.admin.studio.workflows') : null,
        ];
        $alerts = Alert::query()->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->orderByRaw("case when status = 'resolved' then 1 else 0 end"))
            ->when($severity, fn ($q) => $q->where('severity', $severity))->latest('opened_at')->paginate(30)->withQueryString();
        $names = User::query()->whereIn('id', collect($alerts->items())->pluck('acknowledged_by')->filter())->pluck('name', 'id');

        return Inertia::render('AdminAlertCenter', $layout + [
            'filters' => ['status' => $status, 'severity' => $severity],
            'counts' => Alert::query()->whereIn('status', [Alert::OPEN, Alert::ACKNOWLEDGED])->selectRaw('severity, count(*) as n')->groupBy('severity')->pluck('n', 'severity')->map(fn ($n) => (int) $n),
            'alerts' => $alerts->through(fn (Alert $a) => ['id' => $a->id, 'rule' => $a->rule, 'ruleLabel' => Monitor::RULES[$a->rule][0] ?? $a->rule, 'severity' => $a->severity,
                'status' => $a->status, 'title' => $a->title, 'detail' => $a->detail, 'count' => $a->count, 'openedAt' => $a->opened_at->toIso8601String(),
                'lastSeenAt' => $a->last_seen_at->toIso8601String(), 'acknowledgedAt' => $a->acknowledged_at?->toIso8601String(),
                'acknowledgedBy' => $a->acknowledged_by === null ? null : ($names[$a->acknowledged_by] ?? null), 'resolvedAt' => $a->resolved_at?->toIso8601String(),
                'acknowledge' => $a->status === Alert::OPEN ? route('filament.admin.studio.alert-center.acknowledge', $a) : null]),
            'rules' => collect(Monitor::rules())->map(fn (array $r, string $key) => $r + ['key' => $key, 'label' => Monitor::RULES[$key][0], 'unit' => Monitor::RULES[$key][2]])->values(),
            'minSeverity' => (string) app(SiteSettings::class)->get('alerts_min_severity'),
            'channels' => AlertChannels::configured(),
            'delivery' => NotificationHistory::overview(AdminRole::can($admin, Permission::MAIL)),
        ]);
    }

    public function acknowledge(Request $request, Alert $alert): RedirectResponse
    {
        if ($alert->status === Alert::OPEN) {
            $alert->forceFill(['status' => Alert::ACKNOWLEDGED, 'acknowledged_at' => now(), 'acknowledged_by' => $request->user()?->id])->save();
            Audit::log('alert.acknowledged', null, ['alert' => $alert->id, 'title' => $alert->title]);
        }

        return back()->with('success', __('Acknowledged. It closes by itself when the problem is gone.'));
    }

    public function rules(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rules' => ['required', 'array'],
            'rules.*.enabled' => ['required', 'boolean'],
            'rules.*.threshold' => ['required', 'integer', 'min:1', 'max:100000'],
            'rules.*.severity' => ['required', Rule::in(Alert::SEVERITIES)],
            'rules.*.cooldown' => ['required', 'integer', 'min:0', 'max:1440'],
            'minSeverity' => ['required', Rule::in(Alert::SEVERITIES)],
        ]);
        $rules = array_intersect_key($data['rules'], Monitor::RULES);
        app(SiteSettings::class)->set(['alert_rules' => json_encode($rules), 'alerts_min_severity' => $data['minSeverity']]);
        Audit::log('alert.rules_saved', null, ['rules' => count($rules)]);

        return back()->with('success', __('Alert rules saved.'));
    }
}
