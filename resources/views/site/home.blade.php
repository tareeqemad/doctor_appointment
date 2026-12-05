{{--
    The public website's home (vistorahealth.com: SiteController). Plain HTML for people and search
    engines, styled by resources/css/site.css; no JavaScript. The demo button goes to SITE_DEMO_URL,
    and until there is one the page says demos open soon.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vistora: practice software for therapists that answers the phone</title>
    <meta name="description" content="Calls answered, visits booked, forms signed and cards charged while you're with a client. Vistora runs your therapy practice between sessions.">
    <meta property="og:title" content="Vistora: be fully in the room. We'll handle the rest.">
    <meta property="og:description" content="Practice software for therapists: Pulse answers calls and texts, books the visit, sends the forms and charges the saved card.">
    <meta property="og:type" content="website">
    <link rel="canonical" href="{{ rtrim((string) config('app.site_url'), '/') }}/">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @vite(['resources/css/site.css'])
</head>
<body class="site">
<a class="site-skip" href="#main">Skip to the page</a>

<header class="site-header">
    <div class="site-wrap">
        <a class="site-logo" href="/">
            <svg width="30" height="30" viewBox="0 0 30 30" aria-hidden="true"><rect x="3" y="7" width="24" height="18" rx="8" fill="#1E3A8A"/><circle cx="11" cy="16" r="2.6" fill="#fff"/><circle cx="19" cy="16" r="2.6" fill="#fff"/><path d="M15 3v4" stroke="#1E3A8A" stroke-width="2" stroke-linecap="round"/></svg>
            vistora
        </a>
        <nav class="site-nav" aria-label="Main">
            <a href="#day">How it works</a>
            <a href="#pulse">Pulse</a>
            <a href="#switch">Switching</a>
            <a href="#pricing">Pricing</a>
        </nav>
        <div class="site-header-actions">
            <a class="site-sign-in" href="{{ $signInUrl }}">Sign in</a>
            <a class="site-button site-button-primary" href="#demo">Book a demo</a>
        </div>
    </div>
</header>

<main id="main">
    <section class="site-hero">
        <div class="site-wrap site-two">
            <div class="site-hero-copy">
                <span class="site-badge"><span class="site-dot"></span>Practice software for therapists</span>
                <h1>Be fully in the room.<br><span>We'll handle the rest.</span></h1>
                <p class="site-hero-lead">Calls answered, visits booked, forms signed and cards charged, while you're with a client. Vistora runs the practice between sessions, so you don't have to.</p>
                <div class="site-actions">
                    <a class="site-button site-button-primary" href="#demo">Book a 20-minute demo</a>
                    <a class="site-button site-button-quiet" href="#day">See a day with Vistora</a>
                </div>
            </div>
            <div class="site-stage" role="img" aria-label="Pulse, Vistora's assistant, with what it did today: a booked visit, signed forms and a payment">
                <div class="site-stage-glow"></div>
                <svg class="site-pulse" viewBox="0 0 120 120" aria-hidden="true">
                    <path d="M60 14v12" stroke="#1E3A8A" stroke-width="4" stroke-linecap="round"/><circle cx="60" cy="12" r="5" fill="#F59E5B"/>
                    <rect x="18" y="28" width="84" height="64" rx="28" fill="#1E3A8A"/>
                    <rect x="28" y="40" width="64" height="38" rx="19" fill="#fff"/>
                    <circle cx="47" cy="57" r="6" fill="#1E3A8A"/><circle cx="73" cy="57" r="6" fill="#1E3A8A"/>
                    <path d="M51 68c5 4 13 4 18 0" stroke="#1E3A8A" stroke-width="3" fill="none" stroke-linecap="round"/>
                    <rect x="38" y="94" width="44" height="14" rx="7" fill="#1E3A8A"/>
                </svg>
                <div class="site-chip site-chip-booked">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#1E3A8A" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                    <div><b>New client booked</b><span>Thu 6:00 pm · by phone</span></div>
                </div>
                <div class="site-chip site-chip-signed">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#1E3A8A" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h9l4 4v14H6z"/><path d="M9 14l2 2 4-4"/></svg>
                    <div><b>Intake signed</b><span>From their phone, 2 min</span></div>
                </div>
                <div class="site-chip site-chip-paid">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#1E3A8A" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h4"/></svg>
                    <div><b>Paid $150</b><span>Card on file · receipt sent</span></div>
                </div>
            </div>
        </div>
    </section>

    <section class="site-strip" aria-label="What Vistora stands on">
        <div class="site-wrap">
            <b>Built with a practicing LMFT</b>
            <span>Your own Stripe, your own money</span>
            <span>Bring your clients from your old EHR</span>
        </div>
    </section>

    <section id="day" class="site-section site-section-wash">
        <div class="site-wrap site-stack">
            <div class="site-intro">
                <h2>A Tuesday, with Vistora</h2>
                <p class="site-lead">Six sessions. Nothing waiting for you at the end of it.</p>
            </div>
            <div class="site-four">
                <div class="site-moment"><span class="site-time">8:30 am</span><b>Reminders went out</b><span>Two clients moved their visit from a link. Your calendar already shows it.</span></div>
                <div class="site-moment"><span class="site-time">11:10 am</span><b>A new client called</b><span>You were in session. Pulse answered, booked Thursday, and texted the intake forms.</span></div>
                <div class="site-moment"><span class="site-time">3:00 pm</span><b>The note took minutes</b><span>Your template, the diagnosis and codes in order, signed before the next client.</span></div>
                <div class="site-moment"><span class="site-time">6:00 pm</span><b>Everyone has paid</b><span>Saved cards charged, superbills in each client's portal. You go home.</span></div>
            </div>
        </div>
    </section>

    <section class="site-section">
        <div class="site-wrap site-stack">
            <h2 class="site-intro">Three jobs off your plate</h2>
            <div class="site-three">
                <div class="site-job">
                    <span class="site-job-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg></span>
                    <b>Clients find their way in</b>
                    <span>Phone, text or your booking page: every request becomes a visit you'd have chosen, at the times you offer.</span>
                </div>
                <div class="site-job">
                    <span class="site-job-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h9l4 4v14H6z"/><path d="M9 12h7M9 16h5"/></svg></span>
                    <b>Paperwork does itself</b>
                    <span>Intake and consent signed on their phone. Notes from your templates. Couples and families with a chart each.</span>
                </div>
                <div class="site-job">
                    <span class="site-job-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/></svg></span>
                    <b>You get paid</b>
                    <span>The card they saved in your Stripe, charged in a click. Their whole payment history on the chart. Superbills issued for them.</span>
                </div>
            </div>
        </div>
    </section>

    <section id="pulse" class="site-section site-section-tight">
        <div class="site-wrap">
            <div class="site-night site-two">
                <div class="site-intro">
                    <p class="site-eyebrow">Meet Pulse</p>
                    <h2>The receptionist that never puts anyone on hold</h2>
                    <p>Pulse answers your calls and texts in your clinic's words, books only what you allow, and hands a person anything sensitive. If someone says something that worries it, your crisis rules reach a human at once.</p>
                    <a class="site-button site-button-light" href="#demo">Hear Pulse answer a call</a>
                </div>
                <ol class="site-chat" aria-label="A text conversation with Pulse">
                    <li class="site-them">Hi, can I book a first session? Evenings are best.</li>
                    <li class="site-pulse-says">Of course. Thursday at 6:00 or 7:00 pm, with Danielle?</li>
                    <li class="site-them">Six works.</li>
                    <li class="site-pulse-says">You're booked. I've texted you the forms to fill in before Thursday.</li>
                </ol>
            </div>
        </div>
    </section>

    <section id="switch" class="site-section site-section-wash">
        <div class="site-wrap site-two site-two-top">
            <div class="site-intro">
                <h2>Switching takes an afternoon</h2>
                <p class="site-lead">We bring your clients and upcoming visits over, connect your Stripe, and sit with you for the first week.</p>
            </div>
            <ol class="site-steps">
                <li><span class="site-step-number">1</span><span><b>Import your clients</b> from your current EHR or calendar.</span></li>
                <li><span class="site-step-number">2</span><span><b>Connect Stripe</b>: their saved cards come with them.</span></li>
                <li><span class="site-step-number">3</span><span><b>Turn on Pulse</b> when you're ready, with your rules.</span></li>
            </ol>
        </div>
    </section>

    <section class="site-section">
        <div class="site-wrap site-two">
            <div class="site-intro">
                <h2>Your clients' trust, kept by design</h2>
                <p class="site-lead">Not a settings page: the way the database itself is built.</p>
            </div>
            <ul class="site-trust">
                <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E3A8A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg><span><b>Each clinic walled off</b> in the database itself.</span></li>
                <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E3A8A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg><span><b>Every chart opening recorded</b>, in a log no one can rewrite.</span></li>
                <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E3A8A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/></svg><span><b>Two-step sign-in and roles</b>: the front desk never sees notes.</span></li>
                <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E3A8A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg><span><b>Clients sign in on their own address</b>, never where you do.</span></li>
            </ul>
        </div>
    </section>

    <section id="pricing" class="site-section site-section-wash">
        <div class="site-wrap site-stack site-centered">
            <div class="site-intro">
                <h2>One price. Pulse included.</h2>
                <p class="site-lead">Per clinician, per month. No extra for the portal, forms, reminders or Pulse.</p>
            </div>
            <div class="site-plans">
                <div class="site-plan">
                    <b>Starter</b>
                    <p>Your booking page, Pulse by text, reminders and forms.</p>
                    <a class="site-button site-button-soft" href="#demo">Ask for pricing</a>
                </div>
                <div class="site-plan site-plan-full">
                    <b>Practice</b>
                    <p>Everything: Pulse on the phone, the client portal, billing and superbills.</p>
                    <a class="site-button site-button-light" href="#demo">Ask for pricing</a>
                </div>
            </div>
        </div>
    </section>

    <section id="demo" class="site-section">
        <div class="site-wrap site-close">
            <h2>Give yourself back the hour after your last client</h2>
            @if ($demoUrl)
                <p class="site-lead">Twenty minutes, on your own visit types. Bring your questions.</p>
                <a class="site-button site-button-primary" href="{{ $demoUrl }}">Book a demo</a>
            @else
                <p class="site-lead">Demos open soon. Twenty minutes, on your own visit types.</p>
            @endif
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="site-wrap">
        <span>© {{ now()->year }} Vistora Health</span>
        <nav aria-label="Footer">
            <a href="{{ $clientSignInUrl }}">Client sign-in</a>
            <a href="{{ $signInUrl }}">Clinic sign-in</a>
        </nav>
    </div>
</footer>
</body>
</html>
