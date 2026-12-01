@php
    // Logo perusahaan (sama dengan yang dipakai layouts.guest), dihitung di sini agar
    // halaman login berdiri sendiri tanpa mengubah AppServiceProvider.
    $companyLogo = rescue(function () {
        $settings = json_decode(\Illuminate\Support\Facades\Storage::disk('public')->get('settings.json') ?? '{}', true) ?? [];
        $logo = $settings['logo'] ?? null;

        return $logo ? \Illuminate\Support\Facades\Storage::url($logo) : asset('img/logo.png');
    }, asset('img/logo.png'), false);
    $appName = config('app.name', 'WMS');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f1226">
    <title>{{ $appName }} — Masuk</title>
    <link rel="icon" href="{{ $companyLogo }}" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --brand: #4f46e5;
            --brand-2: #7c3aed;
            --ink: #0f172a;
            --muted: #64748b;
            --line: #e2e8f0;
            --danger: #dc2626;
            --night: #0f1226;
        }
        * { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            margin: 0; min-height: 100vh; min-height: 100dvh;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
            font-size: 16px; line-height: 1.5; color: var(--ink);
            background: var(--night);
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        /* ---------- Latar: cahaya lembut + titik halus ---------- */
        .bg { position: fixed; inset: 0; z-index: 0; overflow: hidden; pointer-events: none; }
        .bg::before {
            content: ""; position: absolute; inset: 0;
            background-image: radial-gradient(rgba(255,255,255,.07) 1px, transparent 1px);
            background-size: 26px 26px;
            -webkit-mask-image: radial-gradient(ellipse at center, #000 30%, transparent 75%);
                    mask-image: radial-gradient(ellipse at center, #000 30%, transparent 75%);
        }
        .orb { position: absolute; border-radius: 50%; filter: blur(80px); opacity: .55; will-change: transform; }
        .orb.a { width: 520px; height: 520px; left: -140px; top: -160px; background: #4f46e5; animation: drift-a 22s ease-in-out infinite alternate; }
        .orb.b { width: 460px; height: 460px; right: -120px; bottom: -140px; background: #7c3aed; animation: drift-b 26s ease-in-out infinite alternate; }
        .orb.c { width: 320px; height: 320px; right: 18%; top: -120px; background: #0ea5e9; opacity: .28; animation: drift-a 30s ease-in-out infinite alternate-reverse; }
        @keyframes drift-a { to { transform: translate(90px, 70px) scale(1.12); } }
        @keyframes drift-b { to { transform: translate(-80px, -60px) scale(1.1); } }

        /* ---------- Kartu login ---------- */
        .main {
            position: relative; z-index: 1;
            min-height: 100vh; min-height: 100dvh;
            display: flex; align-items: center; justify-content: center;
            padding: 24px 20px;
        }
        .card {
            width: 100%; max-width: 410px; padding: 38px 32px 34px;
            background: rgba(255,255,255,.96);
            border-radius: 28px;
            box-shadow:
                0 0 0 1px rgba(255,255,255,.35),
                0 40px 80px -24px rgba(0,0,0,.6),
                0 0 90px -20px rgba(99,102,241,.55);
            animation: rise .6s cubic-bezier(.2,.8,.2,1) both;
        }
        @keyframes rise { from { opacity: 0; transform: translateY(18px) scale(.985); } to { opacity: 1; transform: none; } }

        .logo { display: flex; justify-content: center; margin-bottom: 22px; }
        .logo img { max-height: 56px; max-width: 200px; display: block; object-fit: contain; }

        .card h1 { margin: 0 0 6px; text-align: center; font-size: 25px; line-height: 1.2; font-weight: 800; letter-spacing: -.02em; }
        .card .sub { margin: 0 0 28px; text-align: center; color: var(--muted); font-size: 14.5px; }

        .alert {
            display: flex; gap: 10px; align-items: flex-start; margin-bottom: 18px;
            padding: 12px 14px; border-radius: 12px; font-size: 14px;
        }
        .alert svg { flex: none; margin-top: 2px; }
        .alert.ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }

        .field { margin-bottom: 16px; }
        .field label.lbl { display: block; margin-bottom: 7px; font-size: 13.5px; font-weight: 600; color: #334155; }
        .control { position: relative; display: block; }
        .control > svg.lead-ico {
            position: absolute; left: 15px; top: 50%; transform: translateY(-50%);
            color: #94a3b8; pointer-events: none; transition: color .15s;
        }
        .control input[type="text"], .control input[type="password"] {
            width: 100%; height: 52px; padding: 0 16px 0 46px;
            font: inherit; font-size: 16px; color: var(--ink);
            background: #f8fafc; border: 1.5px solid var(--line); border-radius: 14px;
            transition: border-color .15s, box-shadow .15s, background-color .15s;
        }
        .control input::placeholder { color: #94a3b8; }
        .control input:hover { border-color: #cbd5e1; }
        .control input:focus { outline: none; background: #fff; border-color: var(--brand); box-shadow: 0 0 0 4px rgba(79,70,229,.14); }
        .control:focus-within > svg.lead-ico { color: var(--brand); }
        .control.has-toggle input { padding-right: 52px; }
        .field.err .control input { border-color: var(--danger); background: #fffafa; }
        .field.err .control input:focus { box-shadow: 0 0 0 4px rgba(220,38,38,.12); }
        .field .msg { margin-top: 7px; font-size: 13.5px; color: var(--danger); }

        .pw-toggle {
            position: absolute; top: 50%; right: 6px; transform: translateY(-50%);
            width: 40px; height: 40px; display: inline-flex; align-items: center; justify-content: center;
            color: #64748b; background: transparent; border: 0; border-radius: 10px; cursor: pointer;
        }
        .pw-toggle:hover { background: #f1f5f9; color: var(--ink); }
        .pw-toggle:focus-visible { outline: 3px solid rgba(79,70,229,.45); outline-offset: 0; }
        .pw-toggle .off { display: none; }
        .pw-toggle[aria-pressed="true"] .on { display: none; }
        .pw-toggle[aria-pressed="true"] .off { display: block; }

        .remember { position: relative; display: flex; align-items: center; gap: 10px; margin: 4px 0 22px; min-height: 36px; cursor: pointer; font-size: 14.5px; color: #475569; user-select: none; }
        .remember input { position: absolute; opacity: 0; width: 22px; height: 22px; margin: 0; left: 0; }
        .remember .box {
            flex: none; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center;
            border: 1.5px solid #cbd5e1; border-radius: 7px; background: #fff; color: transparent;
            transition: background-color .15s, border-color .15s, color .15s;
        }
        .remember input:checked + .box { background: var(--brand); border-color: var(--brand); color: #fff; }
        .remember input:focus-visible + .box { outline: 3px solid rgba(79,70,229,.45); outline-offset: 2px; }

        .btn-masuk {
            position: relative; width: 100%; height: 54px; border: 0; border-radius: 14px; cursor: pointer;
            font: inherit; font-size: 16px; font-weight: 700; color: #fff;
            background: linear-gradient(135deg, var(--brand), var(--brand-2));
            box-shadow: 0 14px 26px -12px rgba(79,70,229,.8);
            transition: transform .12s, box-shadow .15s, filter .15s;
        }
        .btn-masuk:hover { filter: brightness(1.07); box-shadow: 0 16px 30px -12px rgba(79,70,229,.9); }
        .btn-masuk:active { transform: translateY(1px); }
        .btn-masuk:focus-visible { outline: 3px solid rgba(79,70,229,.5); outline-offset: 3px; }
        .btn-masuk .spin {
            display: none; width: 20px; height: 20px; margin: -3px 8px -3px 0; vertical-align: middle;
            border: 2.5px solid rgba(255,255,255,.4); border-top-color: #fff; border-radius: 50%;
            animation: spin .7s linear infinite;
        }
        .btn-masuk.loading { pointer-events: none; opacity: .85; }
        .btn-masuk.loading .spin { display: inline-block; }
        @keyframes spin { to { transform: rotate(360deg); } }

        @media (max-width: 400px) { .card { padding: 30px 20px 26px; border-radius: 24px; } }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition: none !important; animation: none !important; }
        }
    </style>
</head>
<body>
    <div class="bg" aria-hidden="true">
        <span class="orb a"></span>
        <span class="orb b"></span>
        <span class="orb c"></span>
    </div>

    <main class="main">
        <div class="card">
            <div class="logo"><img src="{{ $companyLogo }}" alt="{{ $appName }}" onerror="this.parentNode.style.display='none'"></div>

            <h1>Selamat datang kembali</h1>
            <p class="sub">Masuk ke akun Anda untuk melanjutkan.</p>

            @if (session('status'))
                <div class="alert ok" role="status">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" id="login-form">
                @csrf

                <div class="field {{ $errors->has('loginname') ? 'err' : '' }}">
                    <label class="lbl" for="loginname">Email</label>
                    <span class="control">
                        <svg class="lead-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <input type="text" id="loginname" name="loginname" value="{{ old('loginname') }}"
                               placeholder="Masukkan akun Anda" required autofocus
                               autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                               @error('loginname') aria-invalid="true" aria-describedby="loginname-err" @enderror>
                    </span>
                    @error('loginname')
                        <div class="msg" id="loginname-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="field {{ $errors->has('password') ? 'err' : '' }}">
                    <label class="lbl" for="login-password">Password</label>
                    <span class="control has-toggle">
                        <svg class="lead-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input type="password" id="login-password" name="password" placeholder="Masukkan password"
                               required autocomplete="current-password"
                               @error('password') aria-invalid="true" aria-describedby="password-err" @enderror>
                        <button type="button" class="pw-toggle" id="login-pw-toggle"
                                aria-controls="login-password" aria-pressed="false" aria-label="Tampilkan password">
                            <svg class="on" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="off" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="m1 1 22 22"/></svg>
                        </button>
                    </span>
                    @error('password')
                        <div class="msg" id="password-err" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <label class="remember">
                    <input type="checkbox" name="remember" checked>
                    <span class="box"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
                    Ingat saya
                </label>

                <button type="submit" class="btn-masuk" id="login-submit">
                    <span class="spin" aria-hidden="true"></span><span class="txt">Masuk</span>
                </button>
            </form>
        </div>
    </main>

<script>
    (function () {
        var input = document.getElementById('login-password');
        var toggle = document.getElementById('login-pw-toggle');
        var form = document.getElementById('login-form');
        var btn = document.getElementById('login-submit');

        if (input && toggle) {
            toggle.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
                toggle.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
                input.focus();
            });
        }

        if (form && btn) {
            var sending = false;
            form.addEventListener('submit', function (e) {
                if (sending) { e.preventDefault(); return; }
                sending = true;
                btn.classList.add('loading');
                btn.setAttribute('aria-busy', 'true');
            });
            // Tombol "kembali" di browser: pulihkan keadaan tombol.
            window.addEventListener('pageshow', function () {
                sending = false;
                btn.classList.remove('loading');
                btn.removeAttribute('aria-busy');
            });
        }
    })();
</script>
</body>
</html>