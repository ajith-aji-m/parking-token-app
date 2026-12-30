<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\OrganisationUpdateRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The admin's business details: name and phone. Always the signed-in admin's own organisation. */
class OrganisationController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/business', [
            'organisation' => $request->user()->organisation->only(['id', 'name', 'phone']),
        ]);
    }

    public function update(OrganisationUpdateRequest $request): RedirectResponse
    {
        $organisation = $request->user()->organisation;
        $data = $request->validated();

        foreach ($data as $field => $value) {
            if ($organisation->{$field} !== $value) {
                $this->audit->log($request->user(), 'organisation.updated', $organisation, $field, $organisation->{$field}, $value);
            }
        }
        $organisation->update($data);

        return to_route('business.edit')->with('success', 'Business details saved.');
    }
}
