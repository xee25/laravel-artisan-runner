@extends('artisan-runner::layout')

@section('title', 'Run a command')

@php
    $result   = $backgroundResult ?? session('artisan_result');
    // The site's own name; the machine's host (an IP-style name on AWS) stays in the tooltip.
    $server   = request()->getHost();
    $waiting  = $background !== null && $backgroundResult === null ? $background : null;
    // Listen whenever something is still queued or running, so the history updates too, not only the run's own page.
    $live     = (bool) ($broadcasting['enabled'] ?? false);
    // With broadcasting the page also hears about other runs in the history; without it, it polls the run it shows.
    $listen   = $waiting !== null || ($live && collect($recentRuns)->contains(fn ($run) => in_array($run['status'], ['queued', 'running'], true)));
    $chosen   = old('command');
    // Seeders and migrations lead: they are the most used.
    $railFor  = ['Change data' => 'red', 'Inspect' => 'blue', 'Maintain' => 'orange'];
    $byGroup  = collect($commands)->groupBy(fn ($command) => $command->group());
    $grouped  = collect(array_keys($railFor))->mapWithKeys(fn ($group) => [$group => $byGroup[$group]]);
@endphp

@section('styles')
        .hdr { z-index: 5; }
        .shell {
            display: grid; grid-template-columns: minmax(340px, 460px) minmax(0, 1fr);
            gap: 20px; padding: 22px 24px 8px;
        }
        .shell > form { grid-column: 1; }
        .shell > .console { grid-column: 2; grid-row: 1 / span 2; }
        @media (max-width: 900px) { .shell { grid-template-columns: 1fr; } .shell > .console { grid-column: 1; grid-row: auto; } .who { display: none; } }

        .panel { background: var(--panel); border: 1px solid var(--border); border-radius: var(--radius-lg); }
        .panel-h {
            display: flex; align-items: center; gap: 9px; padding: 11px 16px;
            border-bottom: 1px solid var(--border); color: var(--text-2);
            font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase;
        }
        .panel-h .push { margin-left: auto; }
        a.btn { text-decoration: none; }

        /* app commands: the same card as the picker's, its fields built from the chosen command's signature */
        .app-commands { align-self: start; }
        .rail-green  { --rail: var(--green); }
        .app-card .cmd-pick { cursor: default; }
        .app-fields { display: contents; }
        .app-card .arg { position: relative; }
        .app-card #app-command-name { padding-right: 32px; }
        .arg-clear { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); display: grid; place-items: center; width: 22px; height: 22px; padding: 0; color: var(--text-3); background: transparent; border: 0; border-radius: var(--radius-sm); cursor: pointer; font-size: 11px; }
        .arg-clear:hover { color: var(--text); background: var(--hover); }
        .arg-clear:focus-visible { outline: 2px solid var(--blue); outline-offset: 1px; }
        .flag { flex: 1 1 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; color: var(--text-2); font-size: 12px; cursor: pointer; }
        .flag input { accent-color: var(--rail); }
        .flag code { color: var(--text); font-family: var(--mono); }
        .flag .flag-help { color: var(--text-3); }
        .app-preview { flex: 1 1 auto; min-width: 0; font-family: var(--mono); font-size: 11px; color: var(--green); overflow-wrap: anywhere; }

        /* run history */
        /* outside .shell, so the sticky output panel stops above it instead of sliding over it */
        /* recent runs: a full-width panel pinned to the bottom of the window, scrolling inside itself */
        :root { --dock-h: 30vh; }
        .dock { position: sticky; bottom: 0; z-index: 4; padding: 12px 24px 16px; background: linear-gradient(to bottom, transparent, var(--bg) 14px); }
        .dock .history { height: var(--dock-h); display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 -12px 32px rgba(0,0,0,.35); }
        .dock-body { display: flex; flex-direction: column; flex: 1; min-height: 0; }
        .dock-toggle { padding: 3px 10px; font-size: 11px; letter-spacing: 0; text-transform: none; }
        .dock-toggle + .dock-toggle { margin-left: 6px; }
        /* maximized: the panel covers the page below the header; not remembered, so the commands are back on the next load */
        body.dock-maximized .dock { position: fixed; top: 52px; left: 0; right: 0; bottom: 0; padding-top: 16px; background: var(--bg); }
        body.dock-maximized .dock .history { height: 100%; }
        /* collapsed: only the header bar stays, and the output panel takes the room back */
        body.dock-collapsed { --dock-h: 44px; }
        body.dock-collapsed .dock-body { display: none; }
        .history-scroll { overflow: auto; min-height: 0; flex: 1; }
        .history thead th { position: sticky; top: 0; background: var(--panel); z-index: 1; }
        .history th.view, .history td.view { width: 1%; text-align: center; }
        .view-link { display: inline-flex; align-items: center; gap: 5px; padding: 2px 10px; border: 1px solid color-mix(in srgb, var(--blue) 45%, transparent); border-radius: 999px; background: var(--blue-bg); color: var(--blue); font-size: 11px; text-decoration: none; }
        .view-link:hover { background: color-mix(in srgb, var(--blue) 24%, transparent); color: var(--text); }
        .view-none { color: var(--text-3); font-size: 11px; }
        .view-pending { font-size: 13px; cursor: help; }
        .view-pending:hover { color: var(--text-2); }
        .history tr.is-current td { background: var(--blue-bg); }
        .history table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .history th, .history td { text-align: left; padding: 9px 16px; border-bottom: 1px solid var(--border-sm); white-space: nowrap; }
        .history th { color: var(--text-3); font-weight: 600; font-size: 11px; letter-spacing: .06em; text-transform: uppercase; }
        .history td.mono { font-family: var(--mono); white-space: normal; overflow-wrap: anywhere; min-width: 240px; }
        .history td.num { text-align: right; font-family: var(--mono); }
        .history .ok { color: var(--green); }
        .history .fail { color: var(--red); }
        .history .warn { color: var(--yellow); }
        .history-empty { padding: 20px 16px; color: var(--text-3); }

        /* command picker */
        .picker { padding: 6px 12px 14px; }
        .group-h { margin: 16px 4px 8px; color: var(--text-3); font-size: 10px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
        /* a panel's how-to, shown from an icon in its header instead of a line of text */
        .info { position: relative; display: inline-grid; place-items: center; width: 22px; height: 22px; color: var(--text-3); border-radius: 50%; cursor: help; }
        .info:hover, .info:focus-visible { color: var(--text); background: var(--hover); outline: 0; }
        .info-tip { position: absolute; top: calc(100% + 6px); right: -6px; z-index: 20; width: 270px; padding: 8px 10px; color: var(--text-2); background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-sm); box-shadow: 0 10px 28px rgba(0,0,0,.4); font-size: 12px; font-weight: 400; letter-spacing: normal; line-height: 1.5; text-transform: none; opacity: 0; visibility: hidden; transition: opacity .12s; }
        .info:hover .info-tip, .info:focus .info-tip { opacity: 1; visibility: visible; }
        .info-tip strong { color: var(--text); }
        .info-tip.from-left { right: auto; left: -6px; }
        .cmd-title .info { width: 20px; height: 20px; margin-left: -2px; font-size: 12px; }
        /* while a command runs, the rest of the list is frozen */
        .picker.is-locked .cmd { cursor: not-allowed; }
        .picker.is-locked .cmd:not(.is-selected) { opacity: .4; }

        /* one card per command: description on top, its own Run button underneath */
        .cmd {
            position: relative; margin-bottom: 8px;
            background: var(--surface); border: 1px solid var(--border-sm); border-radius: var(--radius);
            transition: background .15s, border-color .15s;
            animation: rise .4s cubic-bezier(.2,.8,.2,1) both; animation-delay: calc(var(--i) * 35ms);
        }
        .cmd::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--rail); border-radius: var(--radius) 0 0 var(--radius); opacity: .5; transition: opacity .15s; }
        .cmd:hover, .cmd:focus-within { z-index: 2; }
        .cmd:hover { background: var(--hover); }
        .cmd.is-selected { background: color-mix(in srgb, var(--rail) 9%, var(--surface)); border-color: color-mix(in srgb, var(--rail) 55%, transparent); }
        .cmd.is-selected::before { opacity: 1; }
        .cmd-pick { display: block; padding: 10px 12px 4px 16px; cursor: pointer; }
        .cmd-pick input { position: absolute; opacity: 0; pointer-events: none; }
        .cmd-title { display: flex; align-items: center; gap: 8px; font-weight: 700; }
        .cmd-icon {
            --accent: var(--text-2);
            width: 28px; height: 28px; flex-shrink: 0; display: grid; place-items: center; border-radius: 8px; font-size: 14px;
            color: var(--accent);
            background: color-mix(in srgb, var(--accent) 14%, transparent);
            border: 1px solid color-mix(in srgb, var(--accent) 32%, transparent);
            transition: background .15s, border-color .15s;
        }
        .cmd:hover .cmd-icon, .cmd.is-selected .cmd-icon { background: color-mix(in srgb, var(--accent) 24%, transparent); border-color: var(--accent); }
        .history .cmd-icon { display: inline-grid; width: 22px; height: 22px; margin-right: 8px; font-size: 11px; vertical-align: middle; }
        .cmd-key { margin-left: auto; color: var(--text-3); font-size: 11px; font-weight: 400; }
        .cmd-desc { display: block; margin-top: 3px; color: var(--text-2); font-size: 12px; }
        .cmd-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; padding: 4px 12px 10px 16px; }
        .cmd-run { margin-left: auto; min-width: 92px; padding: 5px 12px; }
        .cmd-run:enabled { background: var(--rail); border-color: var(--rail); color: #0b1020; }
        .cmd-run:enabled:hover { background: color-mix(in srgb, var(--rail) 82%, #fff); border-color: transparent; color: #0b1020; }
        .cmd-run:disabled { background: transparent; color: var(--text-3); border-color: var(--border); opacity: .7; }
        .rail-blue   { --rail: var(--blue); }
        .rail-orange { --rail: var(--orange); }
        .rail-red    { --rail: var(--red); }
        .cmd-pick:has(input:focus-visible) { outline: 2px solid var(--blue); outline-offset: -2px; border-radius: var(--radius); }

        /* the name input gets a row to itself: migration names are long */
        .arg { flex: 1 1 100%; display: flex; align-items: stretch; min-width: 0; }
        .arg input, .arg select { flex: 1; }
        .arg .prefix { display: grid; place-items: center; padding: 0 9px; color: var(--text-3); background: var(--bg); border: 1px solid var(--border); border-right: 0; border-radius: var(--radius-sm) 0 0 var(--radius-sm); white-space: nowrap; font-size: 11px; }
        .arg input, .arg select { min-width: 0; padding: 7px 10px; color: var(--text); background: var(--bg); border: 1px solid var(--border); border-radius: 0 var(--radius-sm) var(--radius-sm) 0; }
        .arg input:focus-visible, .arg select:focus-visible { outline: 2px solid var(--blue); outline-offset: 1px; }
        .arg input::placeholder { color: var(--text-3); }

        /* seed and migrate-one: a searchable list in the card; seed ticks several, in order, migrate-one picks one */
        .pick-empty, .pick-hint { color: var(--text-3); font-size: 11px; }
        .mig-pick,
        .seed-pick { flex: 1 1 100%; display: flex; flex-direction: column; gap: 6px; min-width: 0; }
        .pick-list { max-height: 232px; overflow: auto; padding: 4px; background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius-sm); }
        .pick-opt { display: flex; align-items: center; gap: 8px; padding: 4px 8px; border-radius: var(--radius-sm); color: var(--text-2); font-family: var(--mono); font-size: 12px; cursor: pointer; }
        .pick-opt[hidden] { display: none; }
        .pick-opt:hover { background: var(--hover); }
        .pick-opt.is-on { color: var(--text); background: color-mix(in srgb, var(--rail) 12%, transparent); }
        .pick-opt input { accent-color: var(--rail); }
        .pick-name { flex: 1; min-width: 0; overflow-wrap: break-word; }
        .pick-none { padding: 8px; color: var(--text-3); font-size: 12px; }
        .seed-clear { margin-left: auto; padding: 0 4px; color: var(--text-3); background: none; border: 0; font-size: 11px; text-decoration: underline; cursor: pointer; }
        .seed-clear:hover { color: var(--text); }
        .seed-panes { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 8px; }
        .seed-pane { display: flex; flex-direction: column; height: 268px; min-width: 0; overflow: hidden; background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius-sm); }
        .seed-search { display: flex; align-items: center; gap: 7px; padding: 0 10px; color: var(--text-3); border-bottom: 1px solid var(--border); cursor: text; }
        .seed-search input { flex: 1; min-width: 0; padding: 8px 0; color: var(--text); background: transparent; border: 0; outline: 0; font-size: 12px; }
        .seed-search:focus-within { box-shadow: inset 0 -1px 0 var(--blue); }
        .seed-avail, .seed-order { flex: 1; margin: 0; padding: 2px 4px 6px; overflow: auto; list-style: none; }
        .seed-group[hidden] { display: none; }
        .seed-group-h { position: sticky; top: 0; z-index: 1; display: flex; justify-content: space-between; padding: 8px 8px 4px; background: var(--bg); color: var(--text-3); font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .seed-add { display: flex; align-items: center; gap: 6px; width: 100%; padding: 4px 8px; color: var(--text-2); background: none; border: 0; border-radius: var(--radius-sm); font-family: var(--mono); font-size: 12px; text-align: left; cursor: pointer; }
        .seed-add[hidden] { display: none; }
        .seed-add:hover, .seed-add:focus-visible { color: var(--text); background: var(--hover); outline: 0; }
        .seed-add i { color: var(--text-3); }
        .seed-add.is-on { color: var(--text-3); }
        .seed-add.is-on i { color: var(--green); }
        .seed-order-h { display: flex; align-items: center; gap: 8px; padding: 8px 10px; color: var(--text-3); border-bottom: 1px solid var(--border); font-size: 11px; font-weight: 600; letter-spacing: .04em; }
        .seed-step { display: flex; align-items: center; gap: 6px; padding: 4px 4px 4px 2px; color: var(--text); border-radius: var(--radius-sm); font-family: var(--mono); font-size: 12px; }
        .seed-step:hover { background: var(--hover); }
        .seed-step.is-dragging { opacity: .45; }
        .seed-step.is-drop { box-shadow: inset 0 2px 0 var(--rail); }
        .seed-grip, .seed-remove { display: grid; place-items: center; flex: none; width: 20px; height: 20px; padding: 0; color: var(--text-3); background: none; border: 0; border-radius: var(--radius-sm); }
        .seed-grip { cursor: grab; }
        .seed-remove { cursor: pointer; }
        .seed-grip:hover, .seed-remove:hover, .seed-grip:focus-visible, .seed-remove:focus-visible { color: var(--text); background: var(--hover); outline: 0; }
        .seed-num { display: grid; place-items: center; flex: none; min-width: 18px; height: 18px; padding: 0 4px; border-radius: 999px; background: var(--rail); color: #0b1020; font-size: 10px; font-weight: 700; }
        .seed-empty { padding: 16px 12px; color: var(--text-3); font-size: 12px; line-height: 1.5; }
        .seed-empty[hidden], .seed-order[hidden] { display: none; }
        @media (max-width: 460px) { .cmd-foot { flex-wrap: wrap; } .cmd-run { width: 100%; } }

        /* console */
        .console { display: flex; flex-direction: column; min-height: 420px; overflow: hidden; position: sticky; top: 74px; align-self: start; max-height: calc(100vh - 96px - var(--dock-h) - 28px); }
        @media (max-width: 900px) { .console { position: static; max-height: none; } }
        .meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 1px; background: var(--border-sm); border-bottom: 1px solid var(--border); }
        .meta div { padding: 9px 14px; background: var(--panel); min-width: 0; }
        .meta dt { color: var(--text-3); font-size: 10px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }
        .meta dd { overflow-wrap: anywhere; }
        .steps { display: grid; gap: 4px; max-height: 216px; margin: 0; padding: 10px 16px; overflow: auto; list-style: none; border-bottom: 1px solid var(--border); font-family: var(--mono); font-size: 12px; }
        .step { display: flex; align-items: center; gap: 8px; color: var(--text-2); }
        .step i { display: inline-block; color: var(--text-3); }
        .step-name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
        .step-meta { color: var(--text-3); font-size: 11px; white-space: nowrap; }
        .step.is-succeeded i { color: var(--green); }
        .step.is-failed i, .step.is-failed .step-meta { color: var(--red); }
        .step.is-running { color: var(--text); }
        .step.is-running i { color: var(--yellow); animation: spin 1s linear infinite; }
        .step.is-skipped .step-name { color: var(--text-3); text-decoration: line-through; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .steps-stop { display: flex; justify-content: flex-end; padding: 8px 16px; border-bottom: 1px solid var(--border); }
        /* The run is laid out for this panel's width (see fitColumns below), so tables and dotted leaders
           reach the right edge; no wrapping, so anything wider still scrolls sideways instead of breaking. */
        .out, .probe { font-family: var(--mono); font-size: 13px; line-height: 1.55; }
        .out { flex: 1; min-height: 0; overflow: auto; padding: 14px 16px; color: #c8f7d6; background: #0a0d13; white-space: pre; tab-size: 4; animation: rise .3s ease both; }
        .probe { position: absolute; visibility: hidden; white-space: pre; pointer-events: none; }
        .out.fail { color: #ffd2d2; }
        .out-empty { flex: 1; display: grid; place-content: center; gap: 6px; padding: 40px 20px; text-align: center; color: var(--text-3); background: #0a0d13; overflow-wrap: anywhere; }
        .out-empty .prompt { color: var(--green); }
        .caret { display: inline-block; width: 8px; height: 15px; margin-left: 3px; vertical-align: -2px; background: var(--green); animation: blink 1.1s steps(1) infinite; }
        @keyframes blink { 50% { opacity: 0; } }
        .trunc { padding: 7px 16px; color: var(--yellow); background: var(--yellow-bg); border-top: 1px solid var(--border); font-size: 12px; }

        .running-bar { height: 2px; background: transparent; overflow: hidden; }
        .is-running .running-bar { background: linear-gradient(90deg, transparent, var(--blue), transparent); background-size: 40% 100%; background-repeat: no-repeat; animation: sweep 1.1s linear infinite; }
        @keyframes sweep { from { background-position: -40% 0; } to { background-position: 140% 0; } }
@endsection

@section('body')
<header class="hdr">
    <div class="brand">
        <span class="logo"><i class="bi bi-terminal"></i></span>
        <span>Artisan Runner</span>
    </div>
    <span class="sep"></span>
    <span class="chip chip-env">{{ $environment }}</span>
    <span class="chip chip-host" title="Commands run on this server only: {{ $host }}"><i class="bi bi-hdd-network"></i> {{ $server }}</span>
    <div class="hdr-right">
        @if (config('artisan-runner.back_url'))
            <a class="btn" href="{{ config('artisan-runner.back_url') }}"><i class="bi bi-arrow-left"></i> Back</a>
        @endif
        <span class="who">{{ $email }}</span>
        @if (config('artisan-runner.logout_url'))
            <form method="POST" action="{{ config('artisan-runner.logout_url') }}">
                @csrf
                <button class="btn" type="submit"><i class="bi bi-box-arrow-right"></i> Sign out</button>
            </form>
        @endif
    </div>
</header>

<div class="shell">
    @if ($appCommands !== [])
        <form id="app-command-form" class="panel app-commands" method="POST" action="{{ route('artisan-runner.app-command') }}" autocomplete="off">
            @csrf
            <div class="panel-h"><i class="bi bi-box-seam"></i> App commands <span class="push">{{ count($appCommands) }}</span>
                <span class="info" tabindex="0" role="img" aria-label="Any artisan command defined in this application; its inputs come from its own signature. Runs in the background on the queue workers."><i class="bi bi-info-circle" aria-hidden="true"></i><span class="info-tip" aria-hidden="true">Any artisan command defined in this application; its inputs come from its own signature. Runs in the background on the queue workers.</span></span>
            </div>

            <div class="picker">
                @if ($errors->any() && old('app_command') !== null)
                    <div class="alert" role="alert" style="margin-top:12px"><i class="bi bi-exclamation-octagon"></i><span>{{ $errors->first() }}</span></div>
                @endif


                <div class="group-h">Run any</div>
                <div class="cmd app-card rail-green" id="app-command-card" style="--i: 0">
                    <div class="cmd-pick">
                        <span class="cmd-title"><i class="bi {{ \Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand::AppCommand->icon() }} cmd-icon" style="--accent: {{ \Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand::AppCommand->iconColor() }}" aria-hidden="true"></i>Run an app command<span class="cmd-key">app-command</span></span>
                        <span class="cmd-desc" id="app-command-description">Search {{ count($appCommands) }} commands by name.</span>
                    </div>
                    <div class="cmd-foot">
                        <div class="arg">
                            <span class="prefix">php artisan</span>
                            <input id="app-command-name" name="app_command" list="app-command-list" value="{{ old('app_command') }}"
                                   placeholder="Type to search" aria-label="App command" spellcheck="false" autocapitalize="off" required>
                            <button type="button" class="arg-clear" id="app-command-clear" title="Clear" aria-label="Clear the command" hidden><i class="bi bi-x-lg"></i></button>
                        </div>
                        <datalist id="app-command-list">
                            @foreach ($appCommands as $appCommand)
                                <option value="{{ $appCommand['name'] }}">{{ $appCommand['description'] }}</option>
                            @endforeach
                        </datalist>
                        <div id="app-command-fields" class="app-fields"></div>
                        <code id="app-command-preview" class="app-preview"></code>
                        <button class="btn cmd-run" type="submit" id="app-command-run" disabled><i class="bi bi-play-fill"></i> <span>Run</span></button>
                    </div>
                </div>
            </div>
        </form>
        <script type="application/json" id="app-command-data">@json($appCommands)</script>
    @endif

    <form id="run-form" class="panel" method="POST" action="{{ route('artisan-runner.run') }}" autocomplete="off">
        @csrf
        <input type="hidden" name="columns" id="columns" value="">
        <div class="panel-h"><i class="bi bi-list-check"></i> Command
            <span class="info push" tabindex="0" role="img" aria-label="Pick a command, then use its Run button. Runs on {{ $server }} only."><i class="bi bi-info-circle" aria-hidden="true"></i><span class="info-tip" aria-hidden="true">Pick a command, then use its <strong>Run</strong> button. Runs on <strong title="{{ $host }}">{{ $server }}</strong> only.</span></span>
        </div>

        <div class="picker">
            @if ($errors->any() && old('app_command') === null)
                <div class="alert" role="alert" style="margin-top:12px"><i class="bi bi-exclamation-octagon"></i><span>{{ $errors->first() }}</span></div>
            @endif


            @php($i = 0)
            @foreach ($grouped as $group => $items)
                <div class="group-h">{{ $group }}</div>
                @foreach ($items as $command)
                    <div class="cmd rail-{{ $railFor[$group] }} @if ($chosen === $command->value) is-selected @endif" style="--i: {{ $i++ }}">
                        <label class="cmd-pick">
                            <input type="radio" name="command" value="{{ $command->value }}"
                                   data-label="{{ $command->label() }}"
                                   data-confirm="{{ $command->changesData() ? 1 : 0 }}"
                                   @checked($chosen === $command->value) required>
                            <span class="cmd-title"><i class="bi {{ $command->icon() }} cmd-icon" style="--accent: {{ $command->iconColor() }}" aria-hidden="true"></i>{{ $command->label() }}<span class="info" tabindex="0" role="img" aria-label="{{ $command->description() }}"><i class="bi bi-info-circle" aria-hidden="true"></i><span class="info-tip from-left" aria-hidden="true">{{ $command->description() }}</span></span><span class="cmd-key">{{ $command->value }}</span></span>
                        </label>
                        <div class="cmd-foot">
                            @if ($command === \Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand::Seed)
                                @php($seederGroups = collect($seeders)->groupBy(fn (string $seeder) => str_contains($seeder, '\\') ? strstr($seeder, '\\', true) : '')->sortKeys())
                                <div class="seed-pick" id="seed-pick">
                                    <div class="seed-panes">
                                        <div class="seed-pane">
                                            <label class="seed-search"><i class="bi bi-search" aria-hidden="true"></i><input id="seed-search" type="search" placeholder="Search {{ count($seeders) }} seeders" aria-label="Search seeders" spellcheck="false" autocapitalize="off"></label>
                                            <div class="seed-avail" id="seed-avail">
                                                @foreach ($seederGroups as $folder => $names)
                                                    <div class="seed-group">
                                                        <div class="seed-group-h"><span>{{ $folder === '' ? 'Top level' : $folder }}</span><span>{{ count($names) }}</span></div>
                                                        @foreach ($names as $seeder)
                                                            <button type="button" class="seed-add" data-seeder="{{ $seeder }}" title="{{ $seeder }}" aria-pressed="false"><span class="pick-name">{!! preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=\\\\)/', '<wbr>', e($folder === '' ? $seeder : substr($seeder, strlen($folder) + 1))) !!}</span><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
                                                        @endforeach
                                                    </div>
                                                @endforeach
                                                <div class="pick-none" id="seed-none" hidden>No seeder matches.</div>
                                            </div>
                                        </div>
                                        <div class="seed-pane">
                                            <div class="seed-order-h"><span id="seed-count">Run order</span><button type="button" class="seed-clear" id="seed-clear" hidden>Clear</button></div>
                                            <ol class="seed-order" id="seed-order" aria-label="Run order"></ol>
                                            <div class="seed-empty" id="seed-empty">Add seeders from the list. They run top to bottom; drag to reorder.</div>
                                        </div>
                                    </div>
                                    <div id="seed-inputs"></div>
                                </div>
                                <script type="application/json" id="seed-old">@json(array_values(array_filter((array) old('seeder_classes', []), 'is_string')))</script>
                            @elseif ($command === \Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand::MigrateOne)
                                <div class="mig-pick" id="mig-pick">
                                    @if ($migrations['migrations'] === [])
                                        <div class="pick-empty">No pending migrations: every file in database/migrations has run.</div>
                                    @else
                                        <div class="arg">
                                            <span class="prefix">{{ $command->argumentPrefix() }}</span>
                                            <input id="mig-search" type="search" placeholder="Search {{ count($migrations['migrations']) }} {{ $migrations['pending_only'] ? 'pending' : '' }} migrations" aria-label="Search migrations" spellcheck="false" autocapitalize="off">
                                        </div>
                                        <div class="pick-list" role="radiogroup" aria-label="Migrations">
                                            @foreach ($migrations['migrations'] as $migration)
                                                <label class="pick-opt"><input type="radio" name="migration" value="{{ $migration }}" @checked(old('migration') === $migration)><span class="pick-name">{{ $migration }}</span></label>
                                            @endforeach
                                            <div class="pick-none" id="mig-none" hidden>No migration matches.</div>
                                        </div>
                                    @endif
                                    <span class="pick-hint" id="mig-hint">{{ $migrations['pending_only'] ? 'Pending only, in the order migrate runs them.' : 'Which migrations have run could not be read, so every file is listed.' }}</span>
                                </div>
                            @elseif ($command->argumentField())
                                <div class="arg">
                                    <span class="prefix">{{ $command->argumentPrefix() }}</span>
                                    @if ($command->argumentOptions())
                                        <select class="arg-input" name="{{ $command->argumentField() }}" aria-label="{{ $command->label() }}: choose one">
                                            <option value="">{{ $command->argumentPlaceholder() }}</option>
                                            @foreach ($command->argumentOptions() as $option)
                                                <option value="{{ $option }}" @selected(old($command->argumentField()) === $option)>{{ $option }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input class="arg-input" name="{{ $command->argumentField() }}" type="text" value="{{ old($command->argumentField()) }}"
                                               placeholder="{{ $command->argumentPlaceholder() }}" aria-label="{{ $command->label() }}: name" spellcheck="false" autocapitalize="off">
                                    @endif
                                </div>
                            @endif
                            <button class="btn cmd-run" type="submit" data-run="{{ $command->value }}" @if ($chosen !== $command->value) disabled @endif>
                                <i class="bi bi-play-fill"></i> <span>Run</span>
                            </button>
                        </div>
                    </div>
                @endforeach
            @endforeach
        </div>
    </form>

    <section id="console" class="panel console @if ($waiting) is-running @endif" aria-live="polite">
        <div class="panel-h">
            <i class="bi bi-terminal-fill"></i> Output
            @if ($result)
                <span class="chip {{ $result['exit_code'] === 0 ? 'chip-ok' : 'chip-fail' }}">
                    <i class="bi {{ $result['exit_code'] === 0 ? 'bi-check-circle-fill' : 'bi-x-octagon-fill' }}"></i>
                    {{ $result['exit_code'] === 0 ? 'Completed' : ($result['exit_code'] === null ? 'Did not finish' : 'Exit '.$result['exit_code']) }}
                </span>
                <button id="copy-btn" class="btn push" type="button"><i class="bi bi-clipboard"></i> <span>Copy</span></button>
            @endif
        </div>
        <div class="running-bar"></div>

        @if ($result)
            <dl class="meta">
                <div><dt>Command</dt><dd>{{ $result['label'] }}@if ($result['argument']) · {{ $result['argument'] }}@endif</dd></div>
                <div><dt>Server</dt><dd title="{{ $result['host'] }}">{{ $server }}</dd></div>
                <div><dt>Ran at</dt><dd>{{ $result['ran_at'] }}</dd></div>
                <div><dt>Duration</dt><dd>{{ number_format($result['duration_ms'] / 1000, 2) }}s</dd></div>
            </dl>
            @if ($steps !== [])
                @include('artisan-runner::partials.steps', ['steps' => $steps])
            @endif
            <pre id="out" class="out {{ $result['exit_code'] === 0 ? '' : 'fail' }}">{{ $result['output'] !== '' ? $result['output'] : '(no output)' }}</pre>
            @if ($result['truncated'])
                <div class="trunc"><i class="bi bi-scissors"></i> Output was cut at {{ number_format(Xee25\ArtisanRunner\Services\ArtisanRunnerService::MAX_OUTPUT_CHARS) }} characters.</div>
            @endif
        @elseif ($waiting)
            @if ($steps !== [])
                @include('artisan-runner::partials.steps', ['steps' => $steps])
                <form method="POST" action="{{ route('artisan-runner.runs.cancel', ['run' => $waiting['id']]) }}" class="steps-stop" id="stop-form">
                    @csrf
                    <button class="btn" type="submit" title="Skips the seeders that have not started; the one running now finishes first"><i class="bi bi-stop-circle"></i> <span>Stop after the current seeder</span></button>
                </form>
            @endif
            <div class="out-empty" id="waiting" data-run-id="{{ $waiting['id'] }}">
                <div><i class="bi bi-hourglass-split"></i> {{ \Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand::from($waiting['command'])->label() }}@if ($waiting['argument']) · {{ $waiting['argument'] }}@endif</div>
                <div>{{ $waiting['status'] === 'queued' ? 'Queued' : 'Running' }} in the background. This page updates when it finishes; you can leave and come back.</div>
            </div>
        @else
            <div class="out-empty">
                <div><span class="prompt">$</span> php artisan <span id="empty-cmd">…</span><span class="caret"></span></div>
                <div>Pick a command, then run it. Results appear here.</div>
            </div>
        @endif
    </section>

</div>


<div class="dock">
    <section class="panel history">
        <div class="panel-h"><i class="bi bi-clock-history"></i> Recent runs
            <span class="push">@if ($recentRuns !== [])Last {{ count($recentRuns) }}@endif</span>
            <button type="button" class="btn dock-toggle" id="dock-maximize" aria-pressed="false" title="Maximize recent runs">
                <i class="bi bi-arrows-fullscreen"></i><span>Maximize</span>
            </button>
            <button type="button" class="btn dock-toggle" id="dock-toggle" aria-controls="dock-body" aria-expanded="true" title="Hide recent runs">
                <i class="bi bi-chevron-down"></i><span>Hide</span>
            </button>
        </div>
        <div id="dock-body" class="dock-body">
        @if ($recentRuns === [])
            <div class="history-empty">No commands have been run yet.</div>
        @else
            <div class="history-scroll">
                <table>
                    <thead>
                        <tr><th>When</th><th>Who</th><th>Command</th><th>Result</th><th>Server</th><th class="num">Duration</th><th class="view">Output</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($recentRuns as $run)
                            @php($ran = \Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand::tryFrom($run['command']))
                            <tr @class(['is-current' => $background !== null && $background['id'] === $run['id']])>
                                <td>{{ $run['ran_at'] }}</td>
                                <td>{{ $run['email'] !== '' ? $run['email'] : 'user #'.$run['user_id'] }}</td>
                                <td class="mono">@if ($ran)<i class="bi {{ $ran->icon() }} cmd-icon" style="--accent: {{ $ran->iconColor() }}" aria-hidden="true"></i>@endif{{ $run['command'] }}@if ($run['argument'] !== null) · {{ $run['argument'] }}@endif</td>
                                <td>
                                    @if ($run['status'] === 'queued')
                                        <span class="warn"><i class="bi bi-hourglass"></i> Queued</span>
                                    @elseif ($run['status'] === 'running')
                                        <span class="warn"><i class="bi bi-hourglass-split"></i> Running</span>
                                    @elseif (! $run['completed'])
                                        <span class="warn"><i class="bi bi-exclamation-triangle-fill"></i> Did not finish</span>
                                    @elseif ($run['exit_code'] === 0)
                                        <span class="ok"><i class="bi bi-check-circle-fill"></i> Completed</span>
                                    @else
                                        <span class="fail"><i class="bi bi-x-octagon-fill"></i> Exit {{ $run['exit_code'] }}</span>
                                    @endif
                                </td>
                                <td title="{{ $run['host'] }}">{{ $run['host'] !== '' ? $server : '—' }}</td>
                                <td class="num">{{ number_format($run['duration_ms'] / 1000, 2) }}s</td>
                                <td class="view">
                                    @if ($ran?->keepsOutput() && $run['status'] === 'finished')
                                        <a class="view-link" href="{{ route('artisan-runner.index', ['run' => $run['id']]) }}" target="_blank" rel="noopener" title="Open this run's saved output in a new tab"><i class="bi bi-terminal"></i> View <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                                    @elseif ($ran?->keepsOutput())
                                        <span class="view-none view-pending" title="Output is available when the run finishes" aria-label="Output is available when the run finishes"><i class="bi bi-info-circle"></i></span>
                                    @else
                                        <span class="view-none view-pending" title="Quick commands keep no output; run it again to see it" aria-label="Quick commands keep no output; run it again to see it"><i class="bi bi-info-circle"></i></span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        </div>
    </section>
</div>
<script>
(function () {
    var key = 'artisan-runner.history-collapsed';
    var toggle = document.getElementById('dock-toggle');
    var maximize = document.getElementById('dock-maximize');

    function setMaximized(on) {
        document.body.classList.toggle('dock-maximized', on);
        maximize.setAttribute('aria-pressed', on ? 'true' : 'false');
        maximize.title = on ? 'Restore recent runs' : 'Maximize recent runs';
        maximize.querySelector('i').className = on ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen';
        maximize.querySelector('span').textContent = on ? 'Restore' : 'Maximize';
    }

    function apply(collapsed) {
        document.body.classList.toggle('dock-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggle.title = collapsed ? 'Show recent runs' : 'Hide recent runs';
        toggle.querySelector('i').className = collapsed ? 'bi bi-chevron-up' : 'bi bi-chevron-down';
        toggle.querySelector('span').textContent = collapsed ? 'Show' : 'Hide';
    }

    var stored = null;
    try { stored = window.localStorage.getItem(key); } catch (e) { stored = null; }
    apply(stored === '1');

    toggle.addEventListener('click', function () {
        var collapsed = !document.body.classList.contains('dock-collapsed');
        if (collapsed) { setMaximized(false); }
        apply(collapsed);
        try { window.localStorage.setItem(key, collapsed ? '1' : '0'); } catch (e) { /* private mode: not remembered */ }
    });

    maximize.addEventListener('click', function () {
        var on = !document.body.classList.contains('dock-maximized');
        if (on && document.body.classList.contains('dock-collapsed')) {
            apply(false);
            try { window.localStorage.setItem(key, '0'); } catch (e) { /* private mode: not remembered */ }
        }
        setMaximized(on);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && document.body.classList.contains('dock-maximized')) { setMaximized(false); }
    });
}());
</script>
@endsection

@section('scripts')
<script>
(function () {
    var form = document.getElementById('run-form');
    var picker = form.querySelector('.picker');
    var cards = Array.prototype.slice.call(form.querySelectorAll('.cmd'));
    var consolePanel = document.getElementById('console');
    var emptyCmd = document.getElementById('empty-cmd');
    var copyButton = document.getElementById('copy-btn');

    var columnsField = document.getElementById('columns');

    function selected() { return form.querySelector('input[name=command]:checked'); }

    // How many characters of the output font fit across the panel, so the command lays its tables
    // and dotted leaders out to the full width. The server accepts 40 to 400.
    function fitColumns() {
        var probe = document.createElement('span');
        probe.className = 'probe';
        probe.textContent = 'MMMMMMMMMM';
        consolePanel.appendChild(probe);
        var charWidth = probe.getBoundingClientRect().width / 10;
        consolePanel.removeChild(probe);

        // 32px of padding plus room for a vertical scrollbar.
        var usable = consolePanel.clientWidth - 32 - 18;
        return Math.max(40, Math.min(400, Math.floor(usable / charWidth)));
    }

    // Only the selected command's Run button is live, and none once a run has started.
    function sync() {
        if (form.dataset.busy === '1') { return; }

        var choice = selected();
        cards.forEach(function (card) {
            var on = !!choice && card.contains(choice);
            card.classList.toggle('is-selected', on);
            card.querySelector('.cmd-run').disabled = !on;
            var argInput = card.querySelector('.arg-input');
            if (argInput) { argInput.required = on; }
        });
        if (emptyCmd) { emptyCmd.textContent = choice ? choice.value : '…'; }
    }

    form.addEventListener('change', sync);
    sync();

    cards.forEach(function (card) {
        var radio = card.querySelector('input[name=command]');
        var argInput = card.querySelector('.arg-input');

        // A click on the card's empty space picks it, like a click on its text.
        card.addEventListener('click', function (event) {
            if (!event.target.closest('button, input, label') && !radio.checked) { radio.click(); }
        });

        if (argInput) {
            // Typing a name means "this command"; Enter runs it.
            argInput.addEventListener('focus', function () { if (!radio.checked) { radio.click(); } });
            argInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    var button = card.querySelector('.cmd-run');
                    if (!button.disabled) { button.click(); }
                }
            });
        }
    });

    // Seed's two panes: the list on the left adds, the run order on the right is what is sent, top to bottom.
    var seed = (function () {
        var box = document.getElementById('seed-pick');
        if (!box) { return null; }

        var card = box.closest('.cmd');
        var radio = card.querySelector('input[name=command]');
        var runLabel = card.querySelector('.cmd-run span');
        var search = document.getElementById('seed-search');
        var adds = Array.prototype.slice.call(box.querySelectorAll('.seed-add'));
        var groups = Array.prototype.slice.call(box.querySelectorAll('.seed-group'));
        var none = document.getElementById('seed-none');
        var count = document.getElementById('seed-count');
        var clear = document.getElementById('seed-clear');
        var list = document.getElementById('seed-order');
        var empty = document.getElementById('seed-empty');
        var inputs = document.getElementById('seed-inputs');
        var order = [];
        var dragged = null;

        function pick() { if (!radio.checked) { radio.click(); } }

        function iconButton(className, label, icon) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = className;
            button.title = label;
            button.setAttribute('aria-label', label);
            button.innerHTML = '<i class="bi ' + icon + '" aria-hidden="true"></i>';
            return button;
        }

        function move(from, to) {
            if (to < 0 || to >= order.length || from === to) { return; }
            order.splice(to, 0, order.splice(from, 1)[0]);
            render();
            list.children[to].querySelector('.seed-grip').focus();
        }

        function step(name, index) {
            var item = document.createElement('li');
            item.className = 'seed-step';
            item.draggable = true;

            var grip = iconButton('seed-grip', 'Move ' + name + ': drag, or use the arrow keys', 'bi-grip-vertical');
            grip.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                    event.preventDefault();
                    move(index, index + (event.key === 'ArrowUp' ? -1 : 1));
                }
            });
            var number = document.createElement('span');
            number.className = 'seed-num';
            number.textContent = String(index + 1);
            var label = document.createElement('span');
            label.className = 'pick-name';
            // Lines break between the words of a CamelCase name and after a namespace separator, never mid-word.
            name.split(/(?<=[a-z0-9])(?=[A-Z])|(?<=\\)/).forEach(function (part, at) {
                if (at > 0) { label.appendChild(document.createElement('wbr')); }
                label.appendChild(document.createTextNode(part));
            });
            var remove = iconButton('seed-remove', 'Remove ' + name, 'bi-x-lg');
            remove.addEventListener('click', function () { order.splice(index, 1); render(); });

            item.addEventListener('dragstart', function (event) {
                dragged = index;
                item.classList.add('is-dragging');
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', name);
            });
            item.addEventListener('dragend', function () {
                dragged = null;
                Array.prototype.forEach.call(list.children, function (other) { other.classList.remove('is-dragging', 'is-drop'); });
            });
            item.addEventListener('dragover', function (event) { if (dragged !== null) { event.preventDefault(); item.classList.add('is-drop'); } });
            item.addEventListener('dragleave', function () { item.classList.remove('is-drop'); });
            item.addEventListener('drop', function (event) {
                event.preventDefault();
                if (dragged !== null) { move(dragged, index); }
            });

            item.appendChild(grip);
            item.appendChild(number);
            item.appendChild(label);
            item.appendChild(remove);
            return item;
        }

        function render() {
            adds.forEach(function (button) {
                var on = order.indexOf(button.dataset.seeder) !== -1;
                button.classList.toggle('is-on', on);
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
                button.querySelector('i').className = 'bi ' + (on ? 'bi-check-lg' : 'bi-plus-lg');
            });
            list.innerHTML = '';
            order.forEach(function (name, index) { list.appendChild(step(name, index)); });
            list.hidden = order.length === 0;
            empty.hidden = order.length !== 0;
            count.textContent = order.length === 0 ? 'Run order' : 'Run order · ' + order.length;
            clear.hidden = order.length === 0;
            if (form.dataset.busy !== '1') { runLabel.textContent = order.length === 0 ? 'Run' : 'Run ' + order.length; }
        }

        adds.forEach(function (button) {
            button.addEventListener('click', function () {
                pick();
                var at = order.indexOf(button.dataset.seeder);
                if (at === -1) { order.push(button.dataset.seeder); } else { order.splice(at, 1); }
                render();
            });
        });

        search.addEventListener('focus', pick);
        search.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') { return; }
            event.preventDefault();
            // Enter adds the first match not yet in the run order.
            var first = adds.filter(function (button) { return !button.hidden && !button.classList.contains('is-on'); })[0];
            if (first) { first.click(); }
        });
        search.addEventListener('input', function () {
            var term = search.value.trim().toLowerCase();
            adds.forEach(function (button) { button.hidden = term !== '' && button.dataset.seeder.toLowerCase().indexOf(term) === -1; });
            groups.forEach(function (group) { group.hidden = group.querySelector('.seed-add:not([hidden])') === null; });
            none.hidden = groups.some(function (group) { return !group.hidden; });
        });

        clear.addEventListener('click', function () { order = []; render(); });

        // After a refused run, put the same seeders back, in the same order.
        JSON.parse(document.getElementById('seed-old').textContent).forEach(function (name) {
            if (order.indexOf(name) === -1 && adds.some(function (button) { return button.dataset.seeder === name; })) { order.push(name); }
        });
        render();

        return {
            ticked: function () { return order.slice(); },
            warn: function () { count.textContent = 'Add at least one seeder to run'; search.focus(); },
            post: function () {
                inputs.innerHTML = '';
                order.forEach(function (name) {
                    var field = document.createElement('input');
                    field.type = 'hidden';
                    field.name = 'seeder_classes[]';
                    field.value = name;
                    inputs.appendChild(field);
                });
            },
        };
    }());

    // Migrate one's list: picking a migration picks the command; only the picked one is sent.
    var migration = (function () {
        var box = document.getElementById('mig-pick');
        if (!box) { return null; }

        var radio = box.closest('.cmd').querySelector('input[name=command]');
        var search = document.getElementById('mig-search');
        var options = Array.prototype.slice.call(box.querySelectorAll('.pick-opt'));
        var none = document.getElementById('mig-none');
        var hint = document.getElementById('mig-hint');

        function pick() { if (!radio.checked) { radio.click(); } }
        function mark() { options.forEach(function (option) { option.classList.toggle('is-on', option.querySelector('input').checked); }); }

        options.forEach(function (option) {
            option.querySelector('input').addEventListener('change', function () { pick(); mark(); });
        });

        if (search) {
            search.addEventListener('focus', pick);
            search.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); } });
            search.addEventListener('input', function () {
                var term = search.value.trim().toLowerCase();
                var shown = 0;
                options.forEach(function (option) {
                    var hide = term !== '' && option.querySelector('input').value.toLowerCase().indexOf(term) === -1;
                    option.hidden = hide;
                    if (!hide) { shown++; }
                });
                none.hidden = shown !== 0;
            });
        }

        mark();

        return {
            chosen: function () { var on = box.querySelector('input[name=migration]:checked'); return on ? on.value : null; },
            warn: function () { hint.textContent = options.length ? 'Pick the migration to run.' : hint.textContent; if (search) { search.focus(); } },
            withhold: function () { options.forEach(function (option) { option.querySelector('input').disabled = true; }); },
        };
    }());

    form.addEventListener('submit', function (event) {
        var choice = selected();
        if (!choice || form.dataset.busy === '1') { event.preventDefault(); return; }

        var seeding = seed !== null && choice.value === 'seed';
        if (seeding && seed.ticked().length === 0) { event.preventDefault(); seed.warn(); return; }

        var migrating = migration !== null && choice.value === 'migrate-one';
        if (migrating && migration.chosen() === null) { event.preventDefault(); migration.warn(); return; }

        var question = seeding
            ? 'Run ' + seed.ticked().length + ' seeder(s), in this order? Seeders write data.\n\n' + seed.ticked().map(function (name, index) { return (index + 1) + '. ' + name; }).join('\n')
            : migrating
                ? 'Run migration ' + migration.chosen() + '? It changes the database schema.'
                : '"' + choice.dataset.label + '" changes data. Run it now?';

        if (choice.dataset.confirm === '1' && !window.confirm(question)) {
            event.preventDefault();
            return;
        }

        if (seeding) { seed.post(); }

        columnsField.value = fitColumns();

        // A name typed or picked under another command must not be sent: the server refuses it.
        if (migration !== null && !migrating) { migration.withhold(); }
        cards.forEach(function (card) {
            var argInput = card.querySelector('.arg-input');
            if (argInput && !card.contains(choice)) { argInput.disabled = true; }
        });

        // One run at a time: freeze the whole list (inert blocks clicks, focus and the arrow keys
        // that would change the radio), so no other command can be picked or started.
        form.dataset.busy = '1';
        picker.classList.add('is-locked');
        picker.setAttribute('inert', '');
        cards.forEach(function (card) { card.querySelector('.cmd-run').disabled = true; });
        choice.closest('.cmd').querySelector('.cmd-run span').textContent = 'Running…';
        consolePanel.classList.add('is-running');
    });

    // Coming back with the back button must not show a page frozen mid-run.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) { window.location.reload(); }
    });

    if (copyButton) {
        copyButton.addEventListener('click', function () {
            var text = document.getElementById('out').innerText;
            var done = function () {
                copyButton.querySelector('span').textContent = 'Copied';
                setTimeout(function () { copyButton.querySelector('span').textContent = 'Copy'; }, 1600);
            };
            if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done); }
        });
    }
}());
</script>
@if ($appCommands !== [])
<script>
(function () {
    var form = document.getElementById('app-command-form');
    var nameInput = document.getElementById('app-command-name');
    var fields = document.getElementById('app-command-fields');
    var description = document.getElementById('app-command-description');
    var preview = document.getElementById('app-command-preview');
    var runButton = document.getElementById('app-command-run');
    var clearButton = document.getElementById('app-command-clear');
    var byName = {};

    JSON.parse(document.getElementById('app-command-data').textContent).forEach(function (command) {
        byName[command.name] = command;
    });

    function field(kind, item) {
        var input = document.createElement('input');
        input.name = kind + '[' + item.name + ']';
        input.dataset.kind = kind;
        input.dataset.name = item.name;
        input.addEventListener('input', updatePreview);
        input.addEventListener('change', updatePreview);

        if (kind === 'options' && !item.value) {
            var flag = document.createElement('label');
            flag.className = 'flag';
            input.type = 'checkbox';
            input.value = '1';
            var name = document.createElement('code');
            name.textContent = '--' + item.name;
            flag.appendChild(input);
            flag.appendChild(name);

            if (item.description) {
                var help = document.createElement('span');
                help.className = 'flag-help';
                help.textContent = item.description;
                flag.appendChild(help);
            }

            return flag;
        }

        var row = document.createElement('div');
        row.className = 'arg';
        var prefix = document.createElement('span');
        prefix.className = 'prefix';
        prefix.textContent = kind === 'arguments' ? item.name + (item.required ? ' *' : '') : '--' + item.name + '=';
        input.type = 'text';
        input.spellcheck = false;
        input.placeholder = item.description || '';
        input.required = kind === 'arguments' && item.required;
        input.setAttribute('aria-label', (kind === 'arguments' ? item.name : '--' + item.name) + (item.description ? ': ' + item.description : ''));
        row.appendChild(prefix);
        row.appendChild(input);

        return row;
    }

    function quote(value) {
        return /^[\w:.\/@=-]+$/.test(value) ? value : JSON.stringify(value);
    }

    function updatePreview() {
        var command = byName[nameInput.value.trim()];
        runButton.disabled = !command;

        if (!command) {
            preview.textContent = '';
            return;
        }

        var parts = [command.name];
        fields.querySelectorAll('input').forEach(function (input) {
            if (input.type === 'checkbox') {
                if (input.checked) { parts.push('--' + input.dataset.name); }
            } else if (input.value.trim() !== '') {
                parts.push(input.dataset.kind === 'options'
                    ? '--' + input.dataset.name + '=' + quote(input.value.trim())
                    : quote(input.value.trim()));
            }
        });
        preview.textContent = 'php artisan ' + parts.join(' ');
    }

    function render() {
        var command = byName[nameInput.value.trim()];
        fields.textContent = '';
        description.textContent = command ? (command.description || command.name) : @json('Search ' . count($appCommands) . ' commands by name.');
        document.getElementById('app-command-card').classList.toggle('is-selected', !!command);
        clearButton.hidden = nameInput.value === '';

        if (command) {
            command.arguments.forEach(function (item) { fields.appendChild(field('arguments', item)); });
            command.options.forEach(function (item) { fields.appendChild(field('options', item)); });
        }

        updatePreview();
    }

    nameInput.addEventListener('input', render);
    clearButton.addEventListener('click', function () {
        nameInput.value = '';
        render();
        nameInput.focus();
    });
    render();

    form.addEventListener('submit', function (event) {
        if (!window.confirm('Run this app command in the background?\n\n' + preview.textContent)) {
            event.preventDefault();
            return;
        }

        runButton.disabled = true;
        runButton.querySelector('span').textContent = 'Queuing…';
    });
}());
</script>
@endif
@if ($listen)
@if ($live)
<script src="https://cdn.jsdelivr.net/npm/pusher-js@8.4.0/dist/web/pusher.min.js"
        integrity="sha384-F0kpynobTwTZnUdhUu3W6P6QcdLW2hKKDTh6ECx+p/osH1JYIKlYqUjNc4ObdiTj" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.16.1/dist/echo.iife.js"
        integrity="sha384-kXMb9TeRl71+fbBi+MgXNRaz6hQlxkKuTq+ZQ3V2KGShvN07Ge/fsCNce1mb/pCB" crossorigin="anonymous"></script>
@endif
<script>
(function () {
    var runId = {{ $waiting ? (int) $waiting['id'] : 'null' }};
    var statusUrl = @json($waiting ? route('artisan-runner.runs.status', ['run' => $waiting['id']]) : null);
    var done = false;

    function finish() {
        if (done) { return; }
        done = true;
        window.location.reload();
    }

    var stepsList = document.getElementById('steps');
    var stopForm = document.getElementById('stop-form');
    var stepIcon = { succeeded: 'bi-check-circle-fill', failed: 'bi-x-octagon-fill', running: 'bi-arrow-repeat', skipped: 'bi-dash-circle' };

    function stepMeta(step) {
        if (step.status === 'succeeded') { return (step.duration_ms / 1000).toFixed(2) + 's'; }
        if (step.status === 'failed') { return step.exit_code === null ? 'Did not finish' : 'Exit ' + step.exit_code; }
        return { running: 'Running…', skipped: 'Skipped' }[step.status] || 'Waiting';
    }

    // Same markup as partials/steps.blade.php.
    function renderSteps(steps) {
        stepsList.innerHTML = '';
        steps.forEach(function (step) {
            var item = document.createElement('li');
            item.className = 'step is-' + step.status;
            var icon = document.createElement('i');
            icon.className = 'bi ' + (stepIcon[step.status] || 'bi-circle');
            icon.setAttribute('aria-hidden', 'true');
            var name = document.createElement('span');
            name.className = 'step-name';
            name.textContent = step.position + '. ' + step.seeder_class;
            var meta = document.createElement('span');
            meta.className = 'step-meta';
            meta.textContent = stepMeta(step);
            item.appendChild(icon);
            item.appendChild(name);
            item.appendChild(meta);
            stepsList.appendChild(item);
        });
    }

    // One check on load and one once subscribed: a fast run can finish before the socket connects, or it may be unreachable.
    function checkStatus() {
        if (statusUrl === null) { return; }
        fetch(statusUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (body) {
                if (!body.data) { return; }
                if (stepsList && body.data.steps && body.data.steps.length) { renderSteps(body.data.steps); }
                if (body.data.status === 'finished') { finish(); }
            });
    }

    if (stopForm) {
        stopForm.addEventListener('submit', function (event) {
            if (!window.confirm('Stop this run? The seeder running now finishes; the ones after it are skipped.')) { event.preventDefault(); return; }
            stopForm.querySelector('button').disabled = true;
        });
    }

    checkStatus();

    @if ($live)
    var echo = new Echo({
        broadcaster: 'pusher',
        key: @json($broadcasting['key']),
        cluster: 'mt1',
        wsHost: @json($broadcasting['host']),
        wsPort: {{ (int) $broadcasting['port'] }},
        wssPort: {{ (int) $broadcasting['port'] }},
        forceTLS: @json($broadcasting['scheme'] === 'https'),
        wsPath: @json($broadcasting['path'] ?? ''),
        enabledTransports: ['ws', 'wss'],
        authEndpoint: @json(url('/broadcasting/auth')),
        auth: { headers: { 'X-CSRF-TOKEN': @json(csrf_token()) } }
    });

    echo.private('artisan-runner.{{ (int) $userId }}')
        .listen('.run.finished', function (event) { if (runId === null || event.id === runId) { finish(); } })
        .listen('.run.step', function (event) { if (event.id === runId) { checkStatus(); } })
        .subscribed(checkStatus);
    @else
    // No broadcasting: ask for the run's progress every few seconds until it finishes.
    setInterval(function () { if (!done) { checkStatus(); } }, 3000);
    @endif
}());
</script>
@endif
@endsection
