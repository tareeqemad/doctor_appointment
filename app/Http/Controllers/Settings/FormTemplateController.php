<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Forms\SaveFormTemplate;
use App\Enums\FormFieldType;
use App\Enums\PatientFormStatus;
use App\Filters\FormTemplateFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\FormTemplateRequest;
use App\Http\Resources\Settings\FormTemplateResource;
use App\Models\FormTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Forms: the intake questionnaires, consents and policies clients fill in and sign. */
class FormTemplateController extends Controller
{
    public function index(): Response
    {
        $filters = FormTemplateFilter::current();

        $query = FormTemplate::ownForms()
            ->with('latestVersion')
            ->withCount([
                'forms as waiting_count' => fn ($forms) => $forms->open(),
                'forms as done_count' => fn ($forms) => $forms->where('status', PatientFormStatus::Completed),
            ])
            ->filter($filters)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id');

        return Inertia::render('settings/Forms', [
            'forms' => Inertia::scroll(fn () => FormTemplateResource::collection((clone $query)->simplePaginate(config('ui.index.per_page'))))->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => collect(FormTemplateFilter::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'fieldTypes' => collect(FormFieldType::cases())->map(fn (FormFieldType $type) => [
                'value' => $type->value, 'label' => $type->label(), 'is_question' => $type->isQuestion(), 'has_options' => $type->hasOptions(),
            ]),
            'figures' => fn () => [
                ['label' => 'Forms', 'value' => FormTemplate::ownForms()->count()],
                ['label' => clinic_words('Sent to new :people'), 'value' => FormTemplate::ownForms()->offered()->where('is_for_new_patients', true)->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        FormTemplateFilter::remember($request);

        return to_route('settings.forms.index');
    }

    public function store(FormTemplateRequest $request, SaveFormTemplate $save): RedirectResponse
    {
        $template = $save->handle(new FormTemplate, $request->templateAttributes(), $request->fields(), $request->boolean('needs_signature'));

        return back()->with('success', "{$template->name} added.");
    }

    public function update(FormTemplateRequest $request, FormTemplate $formTemplate, SaveFormTemplate $save): RedirectResponse
    {
        abort_if($formTemplate->isMeasure(), 404);   // a standard questionnaire is worded as published
        $save->handle($formTemplate, $request->templateAttributes(), $request->fields(), $request->boolean('needs_signature'));

        return back()->with('success', "{$formTemplate->name} saved. Forms already sent keep the questions they were sent with.");
    }
}
