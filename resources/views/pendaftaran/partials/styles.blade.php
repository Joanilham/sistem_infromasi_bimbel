{{-- Self-contained pendaftaran design system (no Tailwind JIT dependency) --}}
<style>
:root {
    --bd-bg: #F8FAFC;
    --bd-surface: #FFFFFF;
    --bd-ink: #0F172A;
    --bd-ink-soft: #334155;
    --bd-muted: #64748B;
    --bd-muted-2: #94A3B8;
    --bd-line: #E2E8F0;
    --bd-line-soft: #F1F5F9;
    --bd-accent: #1D4ED8;
    --bd-accent-dark: #0F2547;
    --bd-accent-soft: #EFF6FF;
    --bd-hover: #F1F5F9;
    --bd-success: #059669;
    --bd-success-soft: #F0FDF4;
    --bd-success-line: #BBF7D0;
    --bd-warning: #B45309;
    --bd-warning-soft: #FFFBEB;
    --bd-warning-line: #FDE68A;
    --bd-danger: #DC2626;
    --bd-danger-soft: #FEF2F2;
    --bd-danger-line: #FECACA;
    --bd-radius: 0.5rem;
    --bd-radius-card: 1rem;
    --bd-font: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    --bd-font-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    --bd-font-serif: 'Newsreader', Georgia, 'Times New Roman', serif;
    --bd-shadow: 0 1px 2px rgba(20, 20, 19, 0.04), 0 8px 24px -16px rgba(20, 20, 19, 0.18);
    --bd-shadow-focus: 0 0 0 3px rgba(225, 77, 42, 0.12);
}

*, *::before, *::after { box-sizing: border-box; }
html { scroll-behavior: smooth; }
html, body { max-width: 100%; }
body {
    margin: 0;
    font-family: var(--bd-font);
    background-color: var(--bd-bg);
    color: var(--bd-ink);
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}
body, button, input, select, textarea { font-family: var(--bd-font); }
[x-cloak] { display: none !important; }
img { max-width: 100%; }
a { color: inherit; text-decoration: none; }

/* ── Layout ─────────────────────────────────────────────────────── */
.bd-container {
    width: 100%;
    max-width: 1720px;
    margin-inline: auto;
    padding-inline: 1rem;
}
@media (min-width: 640px) { .bd-container { padding-inline: 2rem; } }
@media (min-width: 1024px) { .bd-container { padding-inline: 3rem; } }
@media (min-width: 1536px) { .bd-container { padding-inline: 4rem; } }

.bd-main {
    padding-block: 2.5rem 3.5rem;
}
@media (min-width: 640px) { .bd-main { padding-block: 3.5rem 4.5rem; } }

/* ── Navbar ─────────────────────────────────────────────────────── */
.bd-nav {
    position: fixed;
    inset: 0 0 auto 0;
    z-index: 50;
    background: rgba(250, 248, 245, 0.95);
    -webkit-backdrop-filter: blur(16px);
    backdrop-filter: blur(16px);
    border-bottom: 1px solid var(--bd-line);
}
.bd-nav-inner {
    height: 5rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}
.bd-brand { display: flex; align-items: center; gap: 0.75rem; min-width: 0; }
.bd-brand-logo {
    width: 2.5rem; height: 2.5rem; flex-shrink: 0;
    border-radius: 0.75rem; overflow: hidden;
    box-shadow: 0 4px 12px -4px rgba(225, 77, 42, 0.35);
    display: flex; align-items: center; justify-content: center;
}
.bd-brand-logo--framed {
    background: #fff;
    border: 1px solid var(--bd-line);
    padding: 0.375rem;
    box-shadow: none;
    border-radius: 0.5rem;
}
.bd-brand-logo img { width: 100%; height: 100%; object-fit: contain; }
.bd-brand-text { display: flex; flex-direction: column; min-width: 0; }
.bd-brand-name {
    font-size: 1.25rem; font-weight: 900; letter-spacing: -0.02em;
    line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.bd-brand-sub {
    display: none;
    font-size: 10px; font-weight: 600; text-transform: uppercase;
    letter-spacing: 0.14em; color: var(--bd-muted); margin-top: -2px;
}
@media (min-width: 640px) { .bd-brand-sub { display: block; } }
.bd-nav-actions { display: flex; align-items: center; gap: 0.75rem; }
.bd-nav-link {
    font-size: 0.875rem; font-weight: 600; color: var(--bd-ink-soft);
    padding: 0.625rem 1rem; border-radius: var(--bd-radius);
    transition: background-color 0.15s, color 0.15s;
}
.bd-nav-link:hover { background: var(--bd-hover); color: var(--bd-ink); }
@media (max-width: 639px) { .bd-nav-link--desktop { display: none; } }

/* ── Stepper ────────────────────────────────────────────────────── */
.bd-stepper-wrap {
    padding-top: 5rem;
    border-bottom: 1px solid var(--bd-line);
    background: rgba(250, 248, 245, 0.6);
}
.bd-stepper {
    list-style: none;
    display: flex;
    align-items: flex-start;
    max-width: 48rem;
    margin: 0 auto;
    padding: 1.5rem 0;
}
@media (min-width: 640px) { .bd-stepper { padding: 1.75rem 0; } }
.bd-step {
    display: flex; flex-direction: column; align-items: center;
    flex-shrink: 0; gap: 0.5rem;
}
.bd-step-dot {
    width: 2.25rem; height: 2.25rem; border-radius: 999px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.875rem; font-weight: 700;
    border: 2px solid var(--bd-line);
    background: #fff; color: var(--bd-muted-2);
    transition: background-color 0.15s, border-color 0.15s, color 0.15s;
}
.bd-step-dot svg { width: 1rem; height: 1rem; }
.bd-step-label {
    font-size: 11px; font-weight: 600; letter-spacing: -0.01em;
    color: var(--bd-muted-2); white-space: nowrap;
}
@media (min-width: 640px) { .bd-step-label { font-size: 0.75rem; } }
.bd-step.is-active .bd-step-dot { background: var(--bd-ink); border-color: var(--bd-ink); color: #fff; }
.bd-step.is-active .bd-step-label { color: var(--bd-ink); }
.bd-step.is-done .bd-step-dot { background: var(--bd-accent); border-color: var(--bd-accent); color: #fff; }
.bd-step.is-done .bd-step-label { color: var(--bd-accent); }
.bd-step-line {
    flex: 1; height: 1px; margin: 1.125rem 0.5rem 0;
    background: var(--bd-line);
}
@media (min-width: 640px) { .bd-step-line { margin-inline: 0.75rem; } }
.bd-step-line.is-done { background: var(--bd-accent); }

/* ── Cards & typography ─────────────────────────────────────────── */
.bd-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 2rem;
    align-items: start;
    max-width: 64rem;
    margin-inline: auto;
}
@media (min-width: 1024px) {
    .bd-grid { grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 2.5rem; }
    .bd-aside { grid-column: span 5; position: sticky; top: 7rem; }
    .bd-col { grid-column: span 7; }
}
.bd-card {
    background: var(--bd-surface);
    border: 1px solid var(--bd-line);
    border-radius: var(--bd-radius-card);
    padding: 1.5rem;
    box-shadow: var(--bd-shadow);
}
@media (min-width: 640px) { .bd-card { padding: 2.5rem; } }
.bd-eyebrow {
    display: inline-block;
    font-family: var(--bd-font-mono);
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.18em;
    color: var(--bd-muted);
    margin-bottom: 1rem;
}
.bd-title {
    margin: 0 0 1rem;
    font-size: clamp(1.875rem, 4vw, 2.25rem);
    line-height: 1.1;
    letter-spacing: -0.03em;
    font-weight: 800;
    color: var(--bd-ink);
}
.bd-title em {
    font-family: var(--bd-font-serif);
    font-style: italic;
    font-weight: 500;
    color: var(--bd-accent);
}
.bd-lead {
    margin: 0 0 2rem;
    font-size: 1rem;
    line-height: 1.65;
    color: #57534E;
}
.bd-aside-list {
    list-style: none;
    margin: 0;
    padding: 1.5rem 0 0;
    border-top: 1px solid var(--bd-line);
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    font-size: 0.875rem;
    line-height: 1.5;
    color: #57534E;
}
.bd-aside-list li { display: flex; align-items: flex-start; gap: 0.625rem; }
.bd-aside-list .bd-num { color: var(--bd-accent); font-weight: 700; font-variant-numeric: tabular-nums; }
.bd-card-head { margin-bottom: 2rem; }
.bd-card-head h2 {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--bd-ink);
}
.bd-card-head p {
    margin: 0.375rem 0 0;
    font-size: 0.875rem;
    line-height: 1.55;
    color: var(--bd-muted);
}
.bd-section-label { font-family: var(--bd-font-mono); font-size: 0.6875rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.16em; color: var(--bd-ink); padding-bottom: 0.75rem; margin: 0 0 1.25rem; border-bottom: 1px solid var(--bd-line); }
.bd-form-grid { display: grid; grid-template-columns: 1fr; gap: 1.125rem; }
@media (min-width: 640px) { .bd-form-grid { grid-template-columns: 1fr 1fr; gap: 1.25rem 1.5rem; } .bd-col-full { grid-column: 1 / -1; } }
.bd-label { display: block; font-size: 0.8125rem; font-weight: 600; line-height: 1.4; color: var(--bd-ink-soft); margin-bottom: 0.4375rem; }
.bd-req { color: var(--bd-accent); }
.bd-control { width: 100%; padding: 0.75rem 1rem; font-size: 0.9375rem; line-height: 1.4; border: 1px solid var(--bd-line); border-radius: var(--bd-radius); background: #fff; color: var(--bd-ink); outline: none; transition: border-color 0.15s, box-shadow 0.15s; }
.bd-control::placeholder { color: var(--bd-muted-2); }
.bd-control:focus { border-color: var(--bd-accent); box-shadow: var(--bd-shadow-focus); }
.bd-control:disabled { opacity: 0.6; cursor: not-allowed; }
.bd-control.is-invalid { border-color: var(--bd-danger); }
textarea.bd-control { min-height: 6rem; resize: vertical; }
select.bd-control { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2378716C' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 0.875rem center; background-size: 1rem; padding-right: 2.5rem; }
.bd-error { display: block; margin-top: 0.375rem; font-size: 0.75rem; font-weight: 500; color: var(--bd-danger); }
.bd-hint { display: flex; align-items: flex-start; gap: 0.375rem; margin-top: 0.4375rem; font-size: 0.75rem; font-weight: 500; line-height: 1.45; color: var(--bd-warning); }
.bd-hint svg { width: 0.875rem; height: 0.875rem; flex-shrink: 0; margin-top: 0.0625rem; }
.bd-check { display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; color: var(--bd-muted); cursor: pointer; user-select: none; }
.bd-check input { width: 1rem; height: 1rem; accent-color: var(--bd-accent); cursor: pointer; flex-shrink: 0; }
.bd-strength { height: 0.375rem; background: var(--bd-line-soft); border-radius: 999px; overflow: hidden; margin-top: 0.5rem; }
.bd-strength-fill { height: 100%; width: 0; background: var(--bd-muted-2); transition: width 0.3s, background-color 0.3s; }
.bd-strength-label { margin-top: 0.375rem; font-size: 0.75rem; font-weight: 600; color: var(--bd-muted-2); }
.bd-btn-primary { background: var(--bd-accent); color: #fff; border: 1px solid var(--bd-accent); box-shadow: 0 1px 2px rgba(225, 77, 42, 0.2); }
.bd-btn-primary:hover { background: var(--bd-accent-dark); border-color: var(--bd-accent-dark); }
.bd-btn-secondary { background: #fff; color: var(--bd-ink); border: 1px solid var(--bd-line); }
.bd-btn-secondary:hover { background: var(--bd-hover); }
.bd-btn:disabled { opacity: 0.55; cursor: not-allowed; }
.bd-actions { display: flex; flex-direction: column-reverse; gap: 0.75rem; padding-top: 1.75rem; border-top: 1px solid var(--bd-line); margin-top: 2rem; }
@media (min-width: 640px) { .bd-actions { flex-direction: row; align-items: center; justify-content: space-between; } .bd-actions .bd-btn { min-width: 10rem; } }
.bd-alert { border: 1px solid var(--bd-line); border-radius: var(--bd-radius); padding: 0.875rem 1rem; font-size: 0.8125rem; line-height: 1.55; }
.bd-alert-error { background: var(--bd-danger-soft); border-color: var(--bd-danger-line); color: #B91C1C; }
.bd-alert-error ul { margin: 0.375rem 0 0 1.125rem; padding: 0; list-style: disc; }
.bd-alert-warning { background: var(--bd-warning-soft); border-color: var(--bd-warning-line); color: #92400E; }
.bd-alert-info { background: var(--bd-accent-soft); border-color: #F5C6B8; color: #9A3412; }
.bd-note { display: flex; align-items: flex-start; gap: 0.5rem; margin-bottom: 1.25rem; padding: 0.75rem 1rem; font-size: 0.75rem; font-weight: 600; line-height: 1.6; }
.bd-note svg { width: 1rem; height: 1rem; flex-shrink: 0; margin-top: 0.125rem; }
.bd-pay-grid { display: grid; grid-template-columns: 1fr; gap: 0.875rem; margin-bottom: 1.25rem; }
@media (min-width: 640px) { .bd-pay-grid { grid-template-columns: 1fr 1fr; } }
.bd-pay-option { position: absolute; opacity: 0; pointer-events: none; }
.bd-pay-card { display: flex; align-items: flex-start; gap: 0.875rem; height: 100%; padding: 1rem; border: 1.5px solid var(--bd-line); border-radius: 0.75rem; background: #fff; cursor: pointer; transition: border-color 0.15s, background-color 0.15s, box-shadow 0.15s; }
.bd-pay-card:hover { border-color: var(--bd-accent); background: var(--bd-accent-soft); }
.bd-pay-option:checked + .bd-pay-card { border-color: var(--bd-accent); background: var(--bd-accent-soft); box-shadow: var(--bd-shadow-focus); }
.bd-pay-option:checked + .bd-pay-card.is-dp { border-color: var(--bd-warning); background: var(--bd-warning-soft); box-shadow: 0 0 0 3px rgba(180, 83, 9, 0.12); }
.bd-pay-radio { width: 1.125rem; height: 1.125rem; margin-top: 0.125rem; flex-shrink: 0; border: 2px solid #D6D3D1; border-radius: 999px; display: flex; align-items: center; justify-content: center; transition: border-color 0.15s, background-color 0.15s; }
.bd-pay-radio::after { content: ''; width: 0.375rem; height: 0.375rem; border-radius: 999px; background: #fff; opacity: 0; transition: opacity 0.15s; }
.bd-pay-option:checked + .bd-pay-card .bd-pay-radio { border-color: var(--bd-accent); background: var(--bd-accent); }
.bd-pay-option:checked + .bd-pay-card.is-dp .bd-pay-radio { border-color: var(--bd-warning); background: var(--bd-warning); }
.bd-pay-option:checked + .bd-pay-card .bd-pay-radio::after { opacity: 1; }
.bd-pay-title { font-size: 0.9375rem; font-weight: 800; color: var(--bd-ink); letter-spacing: -0.01em; }
.bd-pay-desc { margin-top: 0.125rem; font-size: 0.75rem; line-height: 1.55; color: var(--bd-muted); }
.bd-pay-amount { margin-top: 0.375rem; font-size: 1rem; font-weight: 800; letter-spacing: -0.02em; color: var(--bd-success); }
.bd-pay-amount.is-dp { color: var(--bd-warning); }
.bd-btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.75rem 1.75rem; border-radius: var(--bd-radius); font-size: 0.875rem; font-weight: 600; line-height: 1.25; cursor: pointer; transition: background-color 0.15s, border-color 0.15s, color 0.15s; }
.bd-btn-sm { padding: 0.5rem 1rem; font-size: 0.8125rem; }
.bd-mt { margin-top: 1.25rem; }
.bd-rek-list { display: flex; flex-direction: column; gap: 0.625rem; }
.bd-rek { display: flex; align-items: center; gap: 0.875rem; padding: 0.875rem 1rem; border: 1px solid var(--bd-line); border-radius: 0.625rem; background: #fff; }
.bd-rek-icon { width: 2.625rem; height: 2.625rem; flex-shrink: 0; border-radius: 0.5rem; background: var(--bd-ink); color: #fff; display: flex; align-items: center; justify-content: center; }
.bd-rek-icon svg { width: 1.125rem; height: 1.125rem; }
.bd-rek-bank { font-size: 0.6875rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: var(--bd-muted); }
.bd-rek-no { font-family: var(--bd-font-mono); font-size: 1rem; font-weight: 800; letter-spacing: 0.04em; color: var(--bd-ink); }
.bd-rek-name { font-size: 0.75rem; color: var(--bd-muted); }
.bd-summary { padding: 1.25rem; border: 1px solid var(--bd-success-line); border-radius: 0.75rem; background: var(--bd-success-soft); }
.bd-summary.is-dp { background: var(--bd-warning-soft); border-color: var(--bd-warning-line); }
.bd-summary-row { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; font-size: 0.8125rem; }
.bd-summary-row + .bd-summary-row { margin-top: 0.625rem; }
.bd-summary-label { font-weight: 600; line-height: 1.4; color: var(--bd-ink-soft); }
.bd-summary-value { font-weight: 800; white-space: nowrap; text-align: right; color: var(--bd-ink-soft); }
.bd-summary-divider { border: none; border-top: 1px dashed var(--bd-success-line); margin: 0.75rem 0; }
.bd-summary.is-dp .bd-summary-divider { border-top-color: var(--bd-warning-line); }
.bd-summary-total-label { font-size: 0.9375rem; font-weight: 800; color: #065F46; }
.bd-summary.is-dp .bd-summary-total-label { color: #92400E; }
.bd-summary-total-value { font-size: 1.25rem; font-weight: 800; letter-spacing: -0.02em; white-space: nowrap; text-align: right; color: var(--bd-success); }
.bd-summary.is-dp .bd-summary-total-value { color: var(--bd-warning); }
.bd-sisa { margin-top: 0.875rem; padding: 0.875rem 1rem; border: 1px solid #FED7AA; border-radius: 0.625rem; background: #FFF7ED; color: #9A3412; display: flex; flex-direction: column; gap: 0.375rem; }
.bd-sisa-title { font-size: 0.8125rem; font-weight: 600; }
.bd-sisa-amount { font-size: 1.25rem; font-weight: 800; letter-spacing: -0.02em; color: #C2410C; }
.bd-upload { padding: 1.75rem; text-align: center; cursor: pointer; border: 1.5px dashed #D6D3D1; border-radius: 0.75rem; background: var(--bd-bg); transition: border-color 0.15s, background-color 0.15s; }
.bd-upload:hover, .bd-upload.is-dragover { border-color: var(--bd-accent); background: var(--bd-accent-soft); }
.bd-upload > svg { width: 2.25rem; height: 2.25rem; color: var(--bd-muted-2); margin: 0 auto 0.625rem; display: block; }
.bd-upload p { margin: 0; font-size: 0.875rem; color: var(--bd-ink-soft); }
.bd-upload p strong { color: var(--bd-ink); }
.bd-upload small { display: block; margin-top: 0.25rem; font-size: 0.75rem; color: var(--bd-muted); }
.bd-upload img { display: none; max-width: 100%; margin-top: 0.75rem; border-radius: 0.5rem; }
.bd-upload img.is-visible { display: block; margin-inline: auto; }
.bd-terms { display: flex; gap: 0.875rem; align-items: flex-start; margin-top: 1.5rem; padding: 1.125rem; cursor: pointer; user-select: none; border: 1px solid var(--bd-danger-line); border-radius: 0.75rem; background: var(--bd-danger-soft); transition: background-color 0.25s, border-color 0.25s; }
.bd-terms.is-accepted { background: var(--bd-success-soft); border-color: #86EFAC; }
.bd-terms input { width: 1.25rem; height: 1.25rem; margin-top: 0.125rem; flex-shrink: 0; accent-color: var(--bd-success); cursor: pointer; }
.bd-terms-title { margin-bottom: 0.25rem; font-size: 0.9375rem; font-weight: 800; color: #991B1B; transition: color 0.25s; }
.bd-terms-desc { font-size: 0.8125rem; line-height: 1.6; color: #B91C1C; transition: color 0.25s; }
.bd-terms-desc strong { font-weight: 800; color: #7F1D1D; }
.bd-terms.is-accepted .bd-terms-title { color: #166534; }
.bd-terms.is-accepted .bd-terms-desc { color: #15803D; }
.bd-terms.is-accepted .bd-terms-desc strong { color: #14532D; }
.bd-success { text-align: center; max-width: 40rem; margin-inline: auto; }
.bd-success-icon { width: 5rem; height: 5rem; margin: 0 auto 1.25rem; border-radius: 999px; display: flex; align-items: center; justify-content: center; color: #fff; background: linear-gradient(135deg, #10B981, #059669); box-shadow: 0 12px 32px -12px rgba(5, 150, 105, 0.55); }
.bd-success-icon svg { width: 2.25rem; height: 2.25rem; }
.bd-success h1 { margin: 0 0 0.75rem; font-size: 1.5rem; font-weight: 800; letter-spacing: -0.02em; color: var(--bd-ink); }
.bd-success-lead { margin: 0 auto; max-width: 30rem; font-size: 0.9375rem; line-height: 1.7; color: var(--bd-muted); }
.bd-wa { display: inline-flex; align-items: center; gap: 0.5rem; margin-top: 1rem; padding: 0.625rem 1.25rem; border-radius: 999px; background: #25D366; color: #fff; font-size: 0.875rem; font-weight: 700; box-shadow: 0 4px 12px -4px rgba(37, 211, 102, 0.5); transition: filter 0.15s; }
.bd-wa:hover { filter: brightness(0.95); }
.bd-wa svg { width: 1.125rem; height: 1.125rem; }
.bd-nota { margin: 2rem auto 0; max-width: 28rem; padding: 1.5rem; text-align: left; border: 1px dashed #CBD5E1; border-radius: 1rem; background: #F8FAFC; }
.bd-nota-head { display: flex; justify-content: space-between; align-items: center; padding-bottom: 0.75rem; margin-bottom: 1rem; border-bottom: 1px solid #E2E8F0; }
.bd-nota-head h3 { margin: 0; font-size: 1rem; font-weight: 800; color: #334155; }
.bd-badge { padding: 0.25rem 0.625rem; border-radius: 999px; background: #FEF3C7; color: #D97706; font-size: 0.6875rem; font-weight: 700; text-transform: uppercase; }
.bd-nota-body { display: flex; flex-direction: column; gap: 0.75rem; font-size: 0.875rem; }
.bd-nota-body > div { display: flex; justify-content: space-between; gap: 1rem; }
.bd-nota-body span:first-child { color: #64748B; }
.bd-nota-body span:last-child { font-weight: 600; color: var(--bd-ink); text-align: right; }
.bd-nota-total { margin-top: 0.25rem; padding-top: 1rem; border-top: 1px dashed #CBD5E1; }
.bd-nota-total span:first-child { font-weight: 600; color: #64748B; }
.bd-nota-total span:last-child { font-size: 1.0625rem; font-weight: 800; color: var(--bd-success); }
.bd-next { max-width: 26rem; margin: 2rem auto 0; text-align: left; list-style: none; padding: 0; }
.bd-next li { display: flex; align-items: flex-start; gap: 0.75rem; padding: 0.75rem 0; border-bottom: 1px solid #F1F5F9; }
.bd-next li:last-child { border-bottom: none; }
.bd-next-dot { width: 1.75rem; height: 1.75rem; flex-shrink: 0; border-radius: 999px; display: flex; align-items: center; justify-content: center; background: var(--bd-accent-soft); color: var(--bd-accent); font-size: 0.75rem; font-weight: 700; }
.bd-next-text { font-size: 0.8125rem; line-height: 1.55; color: #64748B; }
.bd-next-text strong { display: block; color: var(--bd-ink); }
.bd-end-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 0.75rem; margin-top: 1.75rem; }
.bd-footer { border-top: 1px solid var(--bd-line); background: #fff; padding-block: 1.75rem; }
.bd-footer-inner { display: flex; flex-direction: column; gap: 0.75rem; font-size: 0.8125rem; color: var(--bd-muted); }
@media (min-width: 640px) { .bd-footer-inner { flex-direction: row; align-items: center; justify-content: space-between; } }
.bd-footer-links { display: flex; gap: 1.25rem; font-weight: 600; color: var(--bd-ink-soft); }
.bd-footer-links a:hover { color: var(--bd-accent); }
</style>
