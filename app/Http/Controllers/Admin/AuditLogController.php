<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends AdminController
{
    public function __invoke(Request $request, AuditTrail $trail): Response
    {
        $data = $request->validate([
            'user' => ['nullable', 'integer'],
            'action' => ['nullable', Rule::in(array_keys(AuditTrail::ACTIONS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'The end date must be on or after the start date.']);

        $organisationId = $request->user()->organisation_id;
        $users = User::where('organisation_id', $organisationId)->orderBy('name')->get(['id', 'name']);
        abort_if(isset($data['user']) && ! $users->contains('id', $data['user']), 404);

        // Whole days; the end day is included.
        $day = fn (string $date) => Carbon::createFromFormat('Y-m-d', $date, self::DEFAULT_TIMEZONE)->startOfDay();

        return Inertia::render('audit/index', [
            'logs' => $trail->list(
                $organisationId,
                isset($data['user']) ? (int) $data['user'] : null,
                $data['action'] ?? null,
                isset($data['from']) ? $day($data['from']) : null,
                isset($data['to']) ? $day($data['to'])->addDay() : null,
            ),
            'users' => $users,
            'actions' => AuditTrail::ACTIONS,
            'filters' => [
                'user' => isset($data['user']) ? (int) $data['user'] : null,
                'action' => $data['action'] ?? null,
                'from' => $data['from'] ?? null,
                'to' => $data['to'] ?? null,
            ],
        ]);
    }
}
