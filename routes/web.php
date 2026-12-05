<?php

use App\Enums\PeopleTerm;
use App\Http\Controllers\Account\RecoveryCodeController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\Appointments\AppointmentController;
use App\Http\Controllers\Appointments\CalendarController;
use App\Http\Controllers\Appointments\ChangeAppointmentStatusController;
use App\Http\Controllers\Appointments\ChangeVideoLinkController;
use App\Http\Controllers\Appointments\FindOpenSlotsController;
use App\Http\Controllers\Appointments\LookUpPatientsController;
use App\Http\Controllers\Appointments\MarkAttendanceController;
use App\Http\Controllers\Appointments\MoveVisitController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ClinicChoiceController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\OwnPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\ScreenLockController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Booking\BookingCodeController;
use App\Http\Controllers\Booking\BookingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Inbox\CallerCodeController;
use App\Http\Controllers\Inbox\InboxController;
use App\Http\Controllers\Inbox\InboxItemController;
use App\Http\Controllers\Inbox\TaskController;
use App\Http\Controllers\Inbox\TaskTextController;
use App\Http\Controllers\Inbox\TextTimesController;
use App\Http\Controllers\Inbox\VisitRequestController;
use App\Http\Controllers\Messages\PreviewMessageWordingController;
use App\Http\Controllers\Notes\NoteController;
use App\Http\Controllers\Notes\OrderVisitDiagnosesController;
use App\Http\Controllers\Notes\UpdateVisitBillingController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientDuplicateController;
use App\Http\Controllers\PatientLinks\FormsLinkController;
use App\Http\Controllers\PatientLinks\TimesLinkController;
use App\Http\Controllers\PatientLinks\VisitLinkController;
use App\Http\Controllers\Patients\ClientCareController;
use App\Http\Controllers\Patients\ClientDetailsController;
use App\Http\Controllers\Patients\ClientJourneyController;
use App\Http\Controllers\Patients\EmailConsentController;
use App\Http\Controllers\Patients\PatientDiagnosisController;
use App\Http\Controllers\Patients\PatientFormController;
use App\Http\Controllers\Patients\PatientGroupController;
use App\Http\Controllers\Patients\PatientPaymentController;
use App\Http\Controllers\Patients\PortalAccessController;
use App\Http\Controllers\Patients\ReachOutToClientController;
use App\Http\Controllers\Patients\SearchDiagnosisCodesController;
use App\Http\Controllers\Patients\SuperbillController;
use App\Http\Controllers\Patients\UpdateMessagePrivacyController;
use App\Http\Controllers\Patients\UpdatePatientReferralController;
use App\Http\Controllers\Platform;
use App\Http\Controllers\Portal\AccountController as PortalAccountController;
use App\Http\Controllers\Portal\ClinicController as PortalClinicController;
use App\Http\Controllers\Portal\DetailsController as PortalDetailsController;
use App\Http\Controllers\Portal\DocumentController as PortalDocumentController;
use App\Http\Controllers\Portal\FormController as PortalFormController;
use App\Http\Controllers\Portal\HomeController as PortalHomeController;
use App\Http\Controllers\Portal\InvitationController as PortalInvitationController;
use App\Http\Controllers\Portal\SignInCodeController as PortalSignInCodeController;
use App\Http\Controllers\Portal\SignInController as PortalSignInController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\ScheduleTemplateController;
use App\Http\Controllers\Settings\AppointmentTypeController;
use App\Http\Controllers\Settings\BillingSettingsController;
use App\Http\Controllers\Settings\BookingSettingsController;
use App\Http\Controllers\Settings\CalendarImportController;
use App\Http\Controllers\Settings\CallerIdentityController;
use App\Http\Controllers\Settings\ClinicProfileController;
use App\Http\Controllers\Settings\ConstantController;
use App\Http\Controllers\Settings\ConstantDetailController;
use App\Http\Controllers\Settings\CrisisAlertsController;
use App\Http\Controllers\Settings\DisplaySettingsController;
use App\Http\Controllers\Settings\EmailController;
use App\Http\Controllers\Settings\EscalationRuleController;
use App\Http\Controllers\Settings\FormTemplateController;
use App\Http\Controllers\Settings\ImportController;
use App\Http\Controllers\Settings\LocationController;
use App\Http\Controllers\Settings\MessageWordingController;
use App\Http\Controllers\Settings\MoveConstantDetailController;
use App\Http\Controllers\Settings\NotesSettingsController;
use App\Http\Controllers\Settings\PatientTextsController;
use App\Http\Controllers\Settings\PaymentsController;
use App\Http\Controllers\Settings\PulseOverviewController;
use App\Http\Controllers\Settings\SettingsHomeController;
use App\Http\Controllers\Settings\StaffController;
use App\Http\Controllers\Settings\TextingController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TimeOffController;
use App\Support\ClientHost;
use App\Support\SiteHost;
use Illuminate\Support\Facades\Route;

// The public website, on its own host when there is one (SiteHost: SITE_URL); else none.
if (SiteHost::domain() !== null) {
    Route::domain(SiteHost::domain())->get('/', SiteController::class)->name('site.home');
}

/** The person's own sign-in security: in the clinic app (account.*) and the platform console (platform.account.*). */
$accountRoutes = function (): void {
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('security', [SecurityController::class, 'show'])->name('security');
        Route::post('two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
        Route::put('two-factor', [TwoFactorController::class, 'update'])->middleware('throttle:two-factor')->name('two-factor.update');
        Route::delete('two-factor', [TwoFactorController::class, 'destroy'])->middleware('throttle:two-factor')->name('two-factor.destroy');
        Route::post('recovery-codes', [RecoveryCodeController::class, 'store'])->middleware('throttle:recovery-codes')->name('recovery-codes.store');
    });
};

// What clients open, on their own host when there is one (ClientHost: CLIENT_URL); else the app's.
Route::domain(ClientHost::domain())->group(function () {
    // The clinic's public booking page: no account, the clinic from the URL (ResolveBookingClinic).
    Route::prefix('book/{clinic}')->name('booking.')->middleware('booking')->group(function () {
        Route::get('/', [BookingController::class, 'show'])->name('show');
        Route::post('slots', [BookingController::class, 'slots'])->middleware('throttle:booking-slots')->name('slots');
        Route::post('/', [BookingController::class, 'store'])->middleware('throttle:booking-book')->name('store');
        Route::post('code', [BookingCodeController::class, 'send'])->middleware('throttle:booking-code')->name('code.send');
        Route::post('code/check', [BookingCodeController::class, 'check'])->middleware('throttle:booking-code-check')->name('code.check');
        Route::get('booked', [BookingController::class, 'booked'])->name('booked');
    });

    // The private link in a visit text: confirm or cancel (ResolvePatientLink finds the clinic from it).
    Route::prefix('v/{token}')->name('visit-link.')->middleware(['patient-link:appointment_action', 'throttle:visit-link'])->group(function () {
        Route::get('/', [VisitLinkController::class, 'show'])->name('show');
        Route::post('unlock', [VisitLinkController::class, 'unlock'])->name('unlock');
        Route::post('confirm', [VisitLinkController::class, 'confirm'])->name('confirm');
        Route::post('cancel', [VisitLinkController::class, 'cancel'])->name('cancel');
        Route::post('slots', [VisitLinkController::class, 'slots'])->name('slots');
        Route::post('move', [VisitLinkController::class, 'move'])->name('move');
    });

    // The private link in a forms text: fill in and sign (opens after their date of birth: FormsLinkController).
    Route::prefix('f/{token}')->name('forms-link.')->middleware(['patient-link:intake', 'throttle:forms-link'])->group(function () {
        Route::get('/', [FormsLinkController::class, 'show'])->name('show');
        Route::post('unlock', [FormsLinkController::class, 'unlock'])->name('unlock');
        Route::get('{form}', [FormsLinkController::class, 'edit'])->name('edit');
        Route::post('{form}/save', [FormsLinkController::class, 'save'])->name('save');
        Route::post('{form}/submit', [FormsLinkController::class, 'submit'])->name('submit');
    });

    Route::prefix('t/{token}')->name('times-link.')->middleware(['patient-link:slot_offer', 'throttle:times-link'])->group(function () {
        Route::get('/', [TimesLinkController::class, 'show'])->name('show');
        Route::post('pick', [TimesLinkController::class, 'pick'])->name('pick');
    });

    // The client portal (/portal): a client's own account. The invitation link is public (its token); the rest
    // needs the client's sign-in (guard portal), and the 'portal' middleware opens their own chart at their clinic.
    Route::prefix('portal')->name('portal.')->group(function () {
        Route::middleware(['patient-link:portal_invite', 'throttle:portal-invite'])->group(function () {
            Route::get('invite/{token}', [PortalInvitationController::class, 'show'])->name('invite');
            Route::post('invite/{token}', [PortalInvitationController::class, 'store'])->name('invite.accept');
        });

        Route::middleware('guest:portal')->group(function () {
            Route::get('login', [PortalSignInController::class, 'create'])->name('login');
            Route::post('login', [PortalSignInController::class, 'store'])->name('login.store');
            Route::post('code', [PortalSignInCodeController::class, 'store'])->middleware('throttle:portal-code')->name('code.send');
            Route::get('code', [PortalSignInCodeController::class, 'show'])->name('code');
            Route::post('code/check', [PortalSignInCodeController::class, 'check'])->middleware('throttle:portal-code-check')->name('code.check');
        });

        Route::middleware('auth:portal')->group(function () {
            Route::post('logout', [PortalSignInController::class, 'destroy'])->name('logout');
            Route::get('clinics', [PortalClinicController::class, 'index'])->name('clinics');
            Route::post('clinics/{clinic}', [PortalClinicController::class, 'store'])->name('clinics.choose');
            Route::get('no-clinic', [PortalClinicController::class, 'none'])->name('none');

            Route::middleware(['portal', 'throttle:portal'])->group(function () {
                Route::get('/', [PortalHomeController::class, 'index'])->name('home');
                Route::get('details', [PortalDetailsController::class, 'edit'])->name('details');
                Route::put('details', [PortalDetailsController::class, 'update'])->name('details.update');
                Route::get('forms/{form}', [PortalFormController::class, 'edit'])->name('forms.edit');
                Route::post('forms/{form}/save', [PortalFormController::class, 'save'])->name('forms.save');
                Route::post('forms/{form}/submit', [PortalFormController::class, 'submit'])->name('forms.submit');
                Route::get('account', [PortalAccountController::class, 'edit'])->name('account');
                Route::put('account/password', [PortalAccountController::class, 'update'])->name('account.password');
                Route::get('documents', [PortalDocumentController::class, 'index'])->name('documents');
                Route::get('documents/{superbill}/pdf', [PortalDocumentController::class, 'pdf'])->name('documents.pdf');
            });
        });
    });
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->name('two-factor.verify');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:password-email')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:password-reset')->name('password.store');
});

// Signing out and the lock screen stay open while the screen is locked (EnsureScreenUnlocked).
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/locked', [ScreenLockController::class, 'show'])->name('screen.locked');
    Route::post('/locked', [ScreenLockController::class, 'store'])->name('screen.lock');
    Route::post('/locked/unlock', [ScreenLockController::class, 'unlock'])->name('screen.unlock');
});

Route::middleware(['auth', 'unlocked', 'own-password'])->group(function () use ($accountRoutes) {
    // the browser, while someone is using it: keeps the session going (and says whether it is locked)
    Route::post('/still-here', fn () => response()->noContent())->name('screen.ping');
    // a password someone handed them: they choose their own before anything else (RequireOwnPassword)
    Route::get('/account/password', [OwnPasswordController::class, 'create'])->name('password.choose');
    Route::post('/account/password', [OwnPasswordController::class, 'store'])->name('password.choose.store');

    Route::get('/clinics', [ClinicChoiceController::class, 'index'])->name('clinics.choose');
    Route::post('/clinics/{ulid}', [ClinicChoiceController::class, 'store'])->name('clinics.switch');

    // Clinic workspace: every route below runs inside one clinic (see ResolveOrganization).
    Route::middleware(['tenant', 'people'])->group(function () use ($accountRoutes) {
        Route::redirect('/', '/dashboard');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        $accountRoutes();

        Route::middleware('can:tasks.work')->group(function () {
            Route::get('/inbox', [InboxController::class, 'index'])->name('inbox');
            Route::post('/inbox/filter', [InboxController::class, 'filter'])->name('inbox.filter');
            Route::post('/inbox/tasks/{task:ulid}', [InboxItemController::class, 'task'])->whereUlid('task')->name('inbox.tasks.show');
            Route::post('/inbox/tasks/{task:ulid}/claim', [TaskController::class, 'claim'])->name('inbox.tasks.claim');
            Route::post('/inbox/tasks/{task:ulid}/outcome', [TaskController::class, 'outcome'])->name('inbox.tasks.outcome');
            Route::post('/inbox/tasks/done', [TaskController::class, 'complete'])->name('inbox.tasks.complete');
            Route::post('/inbox/next', [TaskController::class, 'next'])->name('inbox.next');
            Route::post('/inbox/tasks/{task:ulid}/text-times/preview', [TextTimesController::class, 'preview'])->name('inbox.tasks.text-times.preview');
            Route::post('/inbox/tasks/{task:ulid}/text-times', [TextTimesController::class, 'send'])->name('inbox.tasks.text-times');
            Route::post('/inbox/tasks/text-times', [TextTimesController::class, 'sendToMany'])->name('inbox.tasks.text-times.many');
            Route::post('/inbox/tasks/{task:ulid}/texts', [TaskTextController::class, 'store'])->name('inbox.tasks.texts.store');
            Route::middleware('can:patients.view')->group(function () {
                Route::post('/inbox/tasks/{task:ulid}/chart', [TaskController::class, 'linkPatient'])->name('inbox.tasks.patient.link');
                Route::delete('/inbox/tasks/{task:ulid}/chart', [TaskController::class, 'unlinkPatient'])->name('inbox.tasks.patient.unlink');
                Route::post('/inbox/tasks/{task:ulid}/code', [CallerCodeController::class, 'send'])->name('inbox.tasks.code.send');
                Route::post('/inbox/tasks/{task:ulid}/code/check', [CallerCodeController::class, 'check'])->name('inbox.tasks.code.check');
            });
        });
        Route::middleware('can:appointments.book')->group(function () {
            Route::post('/inbox/requests/approve', [VisitRequestController::class, 'approve'])->name('inbox.requests.approve');
            Route::post('/inbox/requests/{appointment:ulid}/decline', [VisitRequestController::class, 'decline'])->name('inbox.requests.decline');
            Route::post('/inbox/requests/{appointment:ulid}/offer-times/preview', [VisitRequestController::class, 'previewTimes'])->name('inbox.requests.offer-times.preview');
            Route::post('/inbox/requests/{appointment:ulid}/offer-times', [VisitRequestController::class, 'offerTimes'])->name('inbox.requests.offer-times');
            Route::post('/inbox/requests/{appointment:ulid}/withdraw', [VisitRequestController::class, 'withdraw'])->name('inbox.requests.withdraw');
        });

        // Progress notes: who writes clinical notes (providers, admins) only
        Route::middleware('can:notes.write')->group(function () {
            Route::get('/notes', [NoteController::class, 'index'])->name('notes.index');
            Route::post('/diagnosis-codes/search', SearchDiagnosisCodesController::class)->name('diagnosis-codes.search');
            Route::get('/visits/{appointment:ulid}/note', [NoteController::class, 'edit'])->name('notes.edit');
            Route::put('/visits/{appointment:ulid}/note', [NoteController::class, 'update'])->name('notes.update');
            Route::post('/visits/{appointment:ulid}/note/sign', [NoteController::class, 'sign'])->name('notes.sign');
            Route::post('/visits/{appointment:ulid}/note/addenda', [NoteController::class, 'addendum'])->name('notes.addenda.store');
            Route::post('/visits/{appointment:ulid}/note/draft', [NoteController::class, 'draft'])->middleware('throttle:note-drafts')->name('notes.draft');
            Route::patch('/visits/{appointment:ulid}/billing', UpdateVisitBillingController::class)->name('notes.billing');
            Route::patch('/visits/{appointment:ulid}/diagnoses', OrderVisitDiagnosesController::class)->name('notes.diagnoses');
        });
        Route::get('/appointments/calendar', CalendarController::class)->middleware('can:appointments.view')->name('appointments.calendar');
        Route::middleware('can:appointments.book')->group(function () {
            Route::post('/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
            Route::post('/appointments/slots', FindOpenSlotsController::class)->name('appointments.slots');
            Route::patch('/appointments/{appointment:ulid}/status', ChangeAppointmentStatusController::class)->name('appointments.status');
            Route::patch('/appointments/{appointment:ulid}/move', MoveVisitController::class)->name('appointments.move');
            Route::patch('/appointments/{appointment:ulid}/attendance', MarkAttendanceController::class)->name('appointments.attendance');
            Route::patch('/appointments/{appointment:ulid}/video', ChangeVideoLinkController::class)->name('appointments.video');
        });

        // The people the clinic sees, under its own word: /clients/… or /patients/… (UseClinicPeopleWord).
        // Named patients.*; route() and peoplePath() make the address, never a written-out word.
        Route::prefix('{people}')->whereIn('people', PeopleTerm::paths())->name('patients.')->group(function () {
            Route::middleware('can:patients.view')->group(function () {
                Route::post('/lookup', LookUpPatientsController::class)->name('lookup');   // the header search, booking, couples
                Route::get('/', [PatientController::class, 'index'])->name('index');
                Route::post('/filter', [PatientController::class, 'filter'])->name('filter');
                Route::get('/{patient}', [PatientController::class, 'show'])->whereUlid('patient')->name('show');
                Route::get('/journey', ClientJourneyController::class)->name('journey');
            });
            Route::patch('/{patient}/referral', UpdatePatientReferralController::class)->middleware('can:patients.edit')->name('referral');
            Route::post('/{patient}/payments', [PatientPaymentController::class, 'store'])->middleware('can:billing.charge')->name('payments.store');
            // superbills: seen and downloaded by billing, previewed, issued, shared and voided by whoever may charge
            Route::get('/{patient}/superbills/{superbill}/pdf', [SuperbillController::class, 'pdf'])->middleware('can:billing.view')->scopeBindings()->name('superbills.pdf');
            Route::middleware('can:billing.charge')->group(function () {
                Route::post('/{patient}/superbills/preview', [SuperbillController::class, 'preview'])->name('superbills.preview');
                Route::post('/{patient}/superbills', [SuperbillController::class, 'store'])->name('superbills.store');
                Route::put('/{patient}/superbills/monthly', [SuperbillController::class, 'monthly'])->name('superbills.monthly');
                Route::post('/{patient}/superbills/{superbill}/share', [SuperbillController::class, 'share'])->middleware('feature:client_portal')->scopeBindings()->name('superbills.share');
                Route::post('/{patient}/superbills/{superbill}/void', [SuperbillController::class, 'void'])->scopeBindings()->name('superbills.void');
            });
            Route::patch('/{patient}/message-privacy', UpdateMessagePrivacyController::class)->middleware('can:patients.edit')->name('message-privacy');
            Route::post('/{patient}/email-consent', [EmailConsentController::class, 'store'])->middleware('can:patients.edit')->name('email-consent.store');
            Route::delete('/{patient}/email-consent', [EmailConsentController::class, 'destroy'])->middleware('can:patients.edit')->name('email-consent.destroy');
            Route::post('/{patient}/reach-out', ReachOutToClientController::class)->middleware('can:tasks.work')->name('reach-out');
            Route::middleware('can:patients.edit')->group(function () {
                // a client's details: a new chart (the charts they may already have looked up as they're typed), or changes to one
                Route::post('/', [ClientDetailsController::class, 'store'])->name('store');
                Route::post('/matches', [ClientDetailsController::class, 'matches'])->middleware('throttle:60,1')->name('matches');
                Route::put('/{patient:ulid}', [ClientDetailsController::class, 'update'])->name('update');
                Route::post('/{patient}/care', [ClientCareController::class, 'store'])->name('care.resume');
                Route::delete('/{patient}/care', [ClientCareController::class, 'destroy'])->name('care.end');
                // a couple or family started from a client's chart
                Route::post('/{patient}/groups', [PatientGroupController::class, 'store'])->middleware('feature:seeing_together')->name('groups.store');
                // intake forms: sent, texted again, taken back
                Route::post('/{patient}/forms', [PatientFormController::class, 'store'])->name('forms.store');
                Route::post('/{patient}/forms/resend', [PatientFormController::class, 'resend'])->name('forms.resend');
                Route::delete('/{patient}/forms/{form}', [PatientFormController::class, 'destroy'])->name('forms.destroy');
                // the client portal: invited (or sent again), or turned off
                Route::post('/{patient}/portal', [PortalAccessController::class, 'store'])->middleware('feature:client_portal')->name('portal.store');
                Route::delete('/{patient}/portal', [PortalAccessController::class, 'destroy'])->middleware('feature:client_portal')->name('portal.destroy');
            });
            // a completed form is clinical: whoever reads notes
            Route::get('/{patient}/forms/{form}', [PatientFormController::class, 'show'])->middleware('can:notes.write')->name('forms.show');
            // diagnoses (ICD-10-CM): their clinicians only, as the database says
            Route::middleware('can:notes.write')->group(function () {
                Route::post('/{patient}/diagnoses', [PatientDiagnosisController::class, 'store'])->name('diagnoses.store');
                Route::patch('/{patient}/diagnoses/{diagnosis}', [PatientDiagnosisController::class, 'update'])->name('diagnoses.update');
            });

            // Couples and families seen together (/clients/together/{group}): for clinics whose specialty sees people together
            Route::prefix('together')->name('together.')->middleware('feature:seeing_together')->group(function () {
                Route::get('/{patientGroup}', [PatientGroupController::class, 'show'])->whereUlid('patientGroup')->middleware('can:patients.view')->name('show');
                Route::middleware('can:patients.edit')->group(function () {
                    Route::post('/{patientGroup}/members', [PatientGroupController::class, 'addMember'])->name('members.store');
                    Route::delete('/{patientGroup}', [PatientGroupController::class, 'destroy'])->name('destroy');
                });
            });

            // Possible duplicate charts: merged or set aside by a person
            Route::prefix('duplicates')->name('duplicates.')->middleware('can:patients.edit')->group(function () {
                Route::get('/', [PatientDuplicateController::class, 'index'])->name('index');
                Route::post('merge', [PatientDuplicateController::class, 'merge'])->name('merge');
                Route::post('dismiss', [PatientDuplicateController::class, 'dismiss'])->name('dismiss');
            });
        });

        Route::prefix('providers')->name('providers.')->middleware('can:staff.manage')->group(function () {
            Route::get('/', [ProviderController::class, 'index'])->name('index');
            Route::post('filter', [ProviderController::class, 'filter'])->name('filter');
            Route::post('/', [ProviderController::class, 'store'])->name('store');
            Route::put('{provider:ulid}', [ProviderController::class, 'update'])->name('update');
        });

        Route::prefix('schedules')->name('schedules.')->middleware('can:schedules.manage')->group(function () {
            Route::get('/', [ScheduleTemplateController::class, 'index'])->name('index');
            Route::post('filter', [ScheduleTemplateController::class, 'filter'])->name('filter');
            Route::post('/', [ScheduleTemplateController::class, 'store'])->name('store');
            Route::put('{scheduleTemplate:ulid}', [ScheduleTemplateController::class, 'update'])->name('update');
        });

        // Time off: the clinic's closures and each provider's time off, and the visits booked on them.
        Route::prefix('time-off')->name('time-off.')->middleware('can:schedules.manage')->group(function () {
            Route::get('/', [TimeOffController::class, 'index'])->name('index');
            Route::post('closures', [TimeOffController::class, 'storeClosure'])->name('closures.store');
            Route::put('closures/{closure:ulid}', [TimeOffController::class, 'updateClosure'])->name('closures.update');
            Route::delete('closures/{closure:ulid}', [TimeOffController::class, 'destroyClosure'])->name('closures.destroy');
            Route::post('holidays', [TimeOffController::class, 'addHolidays'])->name('holidays.store');
            Route::post('absences', [TimeOffController::class, 'storeAbsence'])->name('absences.store');
            Route::put('absences/{absence:ulid}', [TimeOffController::class, 'updateAbsence'])->name('absences.update');
            Route::delete('absences/{absence:ulid}', [TimeOffController::class, 'destroyAbsence'])->name('absences.destroy');
            Route::post('move-visits', [TimeOffController::class, 'moveVisits'])->name('move-visits');
        });

        // Settings: a home, then one page per subject, each saving only its own fields (App\Support\Settings\SettingsMap).
        Route::prefix('settings')->name('settings.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', SettingsHomeController::class)->name('home');
            Route::get('profile', [ClinicProfileController::class, 'show'])->name('profile');
            Route::patch('profile', [ClinicProfileController::class, 'update'])->name('profile.update');
            Route::get('booking', [BookingSettingsController::class, 'show'])->name('booking');
            Route::patch('booking', [BookingSettingsController::class, 'update'])->name('booking.update');
            Route::get('display', [DisplaySettingsController::class, 'show'])->name('display');
            Route::patch('display', [DisplaySettingsController::class, 'update'])->name('display.update');
            Route::get('notes', [NotesSettingsController::class, 'show'])->name('notes');
            Route::patch('notes', [NotesSettingsController::class, 'update'])->name('notes.update');
            Route::get('texts', [PatientTextsController::class, 'show'])->name('texts');
            Route::patch('texts', [PatientTextsController::class, 'update'])->name('texts.update');
            Route::get('billing', [BillingSettingsController::class, 'show'])->name('billing');
            Route::patch('billing', [BillingSettingsController::class, 'update'])->name('billing.update');
            Route::get('payments', [PaymentsController::class, 'show'])->name('payments');
            Route::post('payments/connect', [PaymentsController::class, 'connect'])->name('payments.connect');
            Route::post('payments/sync', [PaymentsController::class, 'sync'])->name('payments.sync');
            Route::post('payments/check', [PaymentsController::class, 'check'])->middleware('throttle:payments-check')->name('payments.check');
            Route::patch('payments/customers/{customer}', [PaymentsController::class, 'match'])->whereNumber('customer')->name('payments.customers.match');
            Route::delete('payments', [PaymentsController::class, 'destroy'])->name('payments.destroy');
            Route::get('email', [EmailController::class, 'show'])->name('email');
            Route::post('email/address', [EmailController::class, 'address'])->name('email.address');
            Route::post('email/connect', [EmailController::class, 'connect'])->middleware('throttle:mailbox-connect')->name('email.connect');
            Route::post('email/{provider}', [EmailController::class, 'startSignIn'])->whereIn('provider', ['google', 'microsoft'])->name('email.sign-in');
            Route::get('email/{provider}/callback', [EmailController::class, 'finishSignIn'])->whereIn('provider', ['google', 'microsoft'])->name('email.sign-in.callback');
            Route::post('email/test', [EmailController::class, 'test'])->middleware('throttle:email-test')->name('email.test');
            Route::post('email/on', [EmailController::class, 'turnOn'])->name('email.on');
            Route::post('email/check', [EmailController::class, 'check'])->middleware('throttle:mailbox-connect')->name('email.check');
            Route::delete('email', [EmailController::class, 'destroy'])->name('email.destroy');
            Route::get('texting', [TextingController::class, 'show'])->name('texting');
            Route::post('texting/connect', [TextingController::class, 'connect'])->name('texting.connect');
            Route::post('texting/number', [TextingController::class, 'number'])->name('texting.number');
            Route::post('texting/test', [TextingController::class, 'test'])->middleware('throttle:texting-test')->name('texting.test');
            Route::post('texting/on', [TextingController::class, 'turnOn'])->name('texting.on');
            Route::post('texting/check', [TextingController::class, 'check'])->name('texting.check');
            Route::delete('texting', [TextingController::class, 'destroy'])->name('texting.destroy');
            Route::get('messages', [MessageWordingController::class, 'index'])->name('messages');
            Route::post('messages/preview', PreviewMessageWordingController::class)->name('messages.preview');
            Route::put('messages/{kind}', [MessageWordingController::class, 'update'])->name('messages.update');
            Route::delete('messages/{kind}', [MessageWordingController::class, 'destroy'])->name('messages.destroy');
            Route::post('messages/{kind}/keep', [MessageWordingController::class, 'keep'])->name('messages.keep');
            Route::get('pulse', [PulseOverviewController::class, 'show'])->name('pulse');
            Route::post('pulse/connections', [PulseOverviewController::class, 'store'])->middleware('throttle:pulse-connections')->name('pulse.connections.store');
            Route::patch('pulse/connections/{apiClient:ulid}/deactivate', [PulseOverviewController::class, 'deactivate'])->name('pulse.connections.deactivate');
            Route::get('caller-identity', [CallerIdentityController::class, 'show'])->name('caller-identity');
            Route::patch('caller-identity', [CallerIdentityController::class, 'update'])->name('caller-identity.update');
            Route::get('crisis-alerts', [CrisisAlertsController::class, 'show'])->name('crisis-alerts');
            Route::post('crisis-alerts/test', [CrisisAlertsController::class, 'test'])->middleware('throttle:crisis-alert-test')->name('crisis-alerts.test');
            Route::patch('crisis-alerts', [CrisisAlertsController::class, 'update'])->name('crisis-alerts.update');
        });

        Route::prefix('settings/pulse-safety')->name('settings.pulse-safety.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [EscalationRuleController::class, 'index'])->name('index');
            Route::put('{rule:ulid}', [EscalationRuleController::class, 'update'])->name('update');
            Route::post('{rule:ulid}/approve', [EscalationRuleController::class, 'approve'])->name('approve');
        });

        // Settings → Import: client lists from another system (an import by its id: no patient data in the URL)
        Route::prefix('settings/import')->name('settings.import.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [ImportController::class, 'index'])->name('index');
            Route::post('/', [ImportController::class, 'store'])->name('store');
            Route::get('{import}', [ImportController::class, 'show'])->whereNumber('import')->name('show');
            // the sessions ahead, from the old system's calendar
            Route::post('calendar', [CalendarImportController::class, 'store'])->middleware('throttle:calendar-import')->name('calendar.store');
            Route::get('calendar/{import}', [CalendarImportController::class, 'show'])->whereNumber('import')->name('calendar.show');
            Route::post('calendar/{import}/check', [CalendarImportController::class, 'check'])->middleware('throttle:calendar-import')->whereNumber('import')->name('calendar.check');
            Route::post('calendar/{import}/run', [CalendarImportController::class, 'run'])->middleware('throttle:calendar-import')->whereNumber('import')->name('calendar.run');
            Route::post('{import}/check', [ImportController::class, 'check'])->whereNumber('import')->name('check');
            Route::post('{import}/run', [ImportController::class, 'run'])->whereNumber('import')->name('run');
            Route::delete('{import}', [ImportController::class, 'destroy'])->whereNumber('import')->name('destroy');
        });

        // Settings → Staff & roles: members by their membership id (a number in a staff-only URL: no patient data)
        Route::prefix('settings/staff')->name('settings.staff.')->middleware('can:staff.manage')->group(function () {
            Route::get('/', [StaffController::class, 'index'])->name('index');
            Route::post('/', [StaffController::class, 'store'])->name('store');
            Route::put('{member}', [StaffController::class, 'update'])->whereNumber('member')->name('update');
            Route::post('{member}/resend', [StaffController::class, 'resend'])->whereNumber('member')->name('resend');
        });

        Route::prefix('settings/forms')->name('settings.forms.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [FormTemplateController::class, 'index'])->name('index');
            Route::post('filter', [FormTemplateController::class, 'filter'])->name('filter');
            Route::post('/', [FormTemplateController::class, 'store'])->name('store');
            Route::put('{formTemplate:ulid}', [FormTemplateController::class, 'update'])->name('update');
        });

        Route::prefix('settings/locations')->name('settings.locations.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [LocationController::class, 'index'])->name('index');
            Route::post('filter', [LocationController::class, 'filter'])->name('filter');
            Route::post('/', [LocationController::class, 'store'])->name('store');
            Route::put('{location:ulid}', [LocationController::class, 'update'])->name('update');
        });

        Route::prefix('settings/visit-types')->name('settings.visit-types.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [AppointmentTypeController::class, 'index'])->name('index');
            Route::post('filter', [AppointmentTypeController::class, 'filter'])->name('filter');
            Route::post('/', [AppointmentTypeController::class, 'store'])->name('store');
            Route::put('{appointmentType:code}', [AppointmentTypeController::class, 'update'])->name('update');
        });

        Route::prefix('settings/constants')->name('settings.constants.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [ConstantController::class, 'index'])->name('index');
            Route::post('filter', [ConstantController::class, 'filter'])->name('filter');
            Route::post('{constant:code}/values', [ConstantDetailController::class, 'store'])->name('values.store');
            Route::patch('{constant:code}/values/{code}', [ConstantDetailController::class, 'update'])->name('values.update');
            Route::post('{constant:code}/values/{code}/move', MoveConstantDetailController::class)->name('values.move');
        });
    });

    // Platform console: the business that runs Vistora. No clinic, no patient data.
    Route::prefix('platform')->name('platform.')->middleware('platform')->group(function () use ($accountRoutes) {
        Route::get('/', Platform\DashboardController::class)->name('dashboard');
        $accountRoutes();

        // every platform staff member sees the clinics; what they may change is by their role (PlatformAbility)
        Route::get('clinics', [Platform\ClinicController::class, 'index'])->name('clinics.index');
        Route::post('clinics/filter', [Platform\ClinicController::class, 'filter'])->name('clinics.filter');
        Route::get('clinics/{organization:ulid}', [Platform\ClinicController::class, 'show'])->name('clinics.show');

        Route::middleware('can:platform.support')->group(function () {
            Route::post('clinics', [Platform\ClinicController::class, 'store'])->name('clinics.store');
            Route::patch('clinics/{organization:ulid}/status', [Platform\ClinicController::class, 'updateStatus'])->name('clinics.status');
            Route::post('clinics/{organization:ulid}/staff/{member}/invitation', [Platform\ClinicStaffController::class, 'resend'])->whereNumber('member')->name('clinics.staff.invitation');
            Route::post('clinics/{organization:ulid}/staff/{member}/temporary-password', [Platform\ClinicStaffController::class, 'temporaryPassword'])->whereNumber('member')->name('clinics.staff.temporary-password');
            Route::patch('clinics/{organization:ulid}/staff/{member}/access', [Platform\ClinicStaffController::class, 'access'])->whereNumber('member')->name('clinics.staff.access');

            Route::get('system', Platform\SystemHealthController::class)->name('system');
            Route::post('system/failed-jobs/{uuid}/retry', [Platform\FailedJobController::class, 'retry'])->whereUuid('uuid')->name('failed-jobs.retry');
            Route::delete('system/failed-jobs/{uuid}', [Platform\FailedJobController::class, 'destroy'])->whereUuid('uuid')->name('failed-jobs.destroy');
        });

        Route::middleware('can:platform.billing')->group(function () {
            Route::put('clinics/{organization:ulid}/subscription', [Platform\SubscriptionController::class, 'update'])->name('clinics.subscription');
            Route::get('plans', [Platform\PlanController::class, 'index'])->name('plans.index');
            Route::post('plans', [Platform\PlanController::class, 'store'])->name('plans.store');
            Route::put('plans/{plan:code}', [Platform\PlanController::class, 'update'])->name('plans.update');
        });

        Route::get('security', Platform\SecurityController::class)->middleware('can:platform.security')->name('security');

        Route::middleware('can:platform.messages')->group(function () {
            Route::get('messages', [Platform\MessageWordingController::class, 'index'])->name('messages.index');
            Route::post('messages/preview', PreviewMessageWordingController::class)->name('messages.preview');
            Route::put('messages/{kind}', [Platform\MessageWordingController::class, 'update'])->name('messages.update');
        });
    });
});
