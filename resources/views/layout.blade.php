<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Artisan Runner</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet"
          integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+"
          crossorigin="anonymous">
    <style>
        /* Tokens match the Log Viewer (resources/views/logs.blade.php) so the ops pages read as one set. */
        :root {
            --bg:        #0e1117;
            --panel:     #161c27;
            --surface:   #1c2333;
            --hover:     #232d40;
            --border:    #2a3245;
            --border-sm: #1e2840;

            --text:      #dde5f0;
            --text-2:    #8b97b0;
            --text-3:    #556070;

            --blue:      #4f8ef7;   --blue-bg:   rgba(79,142,247,.13);
            --red:       #f87171;   --red-bg:    rgba(248,113,113,.13);
            --orange:    #f97316;   --orange-bg: rgba(249,115,22,.13);
            --yellow:    #fbbf24;   --yellow-bg: rgba(251,191,36,.11);
            --green:     #4ade80;   --green-bg:  rgba(74,222,128,.11);

            --radius-sm: 5px;
            --radius:    8px;
            --radius-lg: 12px;
            --mono: 'SF Mono','Fira Code','Cascadia Code','Roboto Mono', monospace;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        button, input { font-family: inherit; font-size: inherit; }
        button { cursor: pointer; }
        [hidden] { display: none !important; }

        body {
            min-height: 100vh;
            background: var(--bg);
            color: var(--text);
            font-family: var(--mono);
            font-size: 13px;
            line-height: 1.55;
            /* faint blueprint grid that fades out toward the bottom */
            background-image:
                linear-gradient(var(--border-sm) 1px, transparent 1px),
                linear-gradient(90deg, var(--border-sm) 1px, transparent 1px);
            background-size: 36px 36px;
            background-attachment: fixed;
        }
        body::before {
            content: ''; position: fixed; inset: 0; pointer-events: none;
            background: radial-gradient(ellipse 80% 60% at 50% 0%, transparent 0%, var(--bg) 78%);
        }
        .page { position: relative; }

        /* header */
        .hdr {
            position: sticky; top: 0; z-index: 5;
            height: 52px; padding: 0 18px;
            display: flex; align-items: center; gap: 12px;
            background: color-mix(in srgb, var(--panel) 92%, transparent);
            backdrop-filter: blur(6px);
            border-bottom: 1px solid var(--border);
        }
        .brand { display: flex; align-items: center; gap: 9px; font-weight: 700; letter-spacing: .03em; }
        .brand .logo {
            width: 28px; height: 28px; display: grid; place-items: center;
            background: var(--blue-bg); color: var(--blue);
            border: 1px solid color-mix(in srgb, var(--blue) 30%, transparent);
            border-radius: var(--radius-sm); font-size: 14px;
        }
        .sep { width: 1px; height: 18px; background: var(--border); }
        .hdr-right { margin-left: auto; display: flex; align-items: center; gap: 8px; min-width: 0; }
        .who { color: var(--text-2); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .chip {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 2px 9px; border-radius: 20px; border: 1px solid currentColor;
            font-size: 10px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap;
        }
        .chip-env  { color: var(--yellow); background: var(--yellow-bg); }
        .chip-host { color: var(--text-2); background: var(--surface); border-color: var(--border); text-transform: none; letter-spacing: 0; }
        .chip-ok   { color: var(--green);  background: var(--green-bg); }
        .chip-fail { color: var(--red);    background: var(--red-bg); }

        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 7px;
            padding: 7px 14px; border-radius: var(--radius-sm);
            border: 1px solid var(--border); background: var(--surface); color: var(--text-2);
            font-weight: 600; transition: background .15s, color .15s, border-color .15s, transform .1s;
        }
        .btn:hover { background: var(--hover); color: var(--text); border-color: var(--text-3); }
        .btn:active { transform: translateY(1px); }
        .btn:focus-visible, .field input:focus-visible { outline: 2px solid var(--blue); outline-offset: 2px; }
        .btn-primary { background: var(--blue); border-color: var(--blue); color: #0b1020; }
        .btn-primary:hover { background: color-mix(in srgb, var(--blue) 86%, #fff); color: #0b1020; border-color: transparent; }
        .btn:disabled { opacity: .45; cursor: not-allowed; }

        .field label { display: block; margin-bottom: 6px; color: var(--text-2); font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
        .field input {
            width: 100%; padding: 9px 11px; color: var(--text);
            background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius-sm);
        }
        .field input::placeholder { color: var(--text-3); }
        .alert {
            display: flex; gap: 9px; padding: 10px 12px; margin-bottom: 14px;
            color: var(--red); background: var(--red-bg);
            border: 1px solid color-mix(in srgb, var(--red) 35%, transparent); border-radius: var(--radius);
        }

        @keyframes rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }

        @yield('styles')
    </style>
</head>
<body>
<div class="page">
    @yield('body')
</div>
@yield('scripts')
</body>
</html>
