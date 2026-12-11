<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Deployment console · {{ config('app.name') }}</title>
    {{-- Self-contained on purpose: no Vite build, fonts or scripts from elsewhere are needed. --}}
    <style>
        :root { --navy: #070b1f; --panel: #0e1430; --line: #1f2850; --text: #e6e9f5; --muted: #98a0c2; --brand: #4f46e5; --cyan: #06b6d4; --ok: #10b981; --warn: #f59e0b; --fail: #ef4444; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: var(--navy); color: var(--text); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background-image: linear-gradient(rgba(79,70,229,.07) 1px, transparent 1px), linear-gradient(90deg, rgba(79,70,229,.07) 1px, transparent 1px); background-size: 40px 40px; }
        a { color: #8fb8ff; }
        .wrap { max-width: 1100px; margin: 0 auto; padding: 32px 20px 64px; }
        header.top { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 28px; flex-wrap: wrap; }
        .brand { display: flex; align-items: center; gap: 12px; font-weight: 700; font-size: 18px; }
        .logo { width: 36px; height: 36px; border-radius: 10px; background: linear-gradient(135deg, var(--brand), var(--cyan)); display: grid; place-items: center; font-weight: 800; color: #fff; }
        .sub { color: var(--muted); font-weight: 500; font-size: 13px; }
        .card { background: var(--panel); border: 1px solid var(--line); border-radius: 16px; padding: 22px; margin-bottom: 20px; }
        .card h2 { margin: 0 0 4px; font-size: 17px; }
        .card p.lead { margin: 0 0 16px; color: var(--muted); font-size: 14px; }
        .btn { appearance: none; border: 0; border-radius: 10px; padding: 10px 16px; font: inherit; font-weight: 600; cursor: pointer; color: #fff; background: linear-gradient(135deg, var(--brand), var(--cyan)); }
        .btn:hover { filter: brightness(1.1); }
        .btn.ghost { background: transparent; border: 1px solid var(--line); color: var(--text); }
        .btn.danger { background: #b91c1c; }
        input[type=password] { width: 100%; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--line); background: #0a0f26; color: var(--text); font: inherit; }
        input[type=password]:focus { outline: 2px solid var(--brand); border-color: transparent; }
        .alert { border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; font-size: 14px; }
        .alert.fail { background: rgba(239,68,68,.12); border: 1px solid rgba(239,68,68,.4); }
        .alert.ok { background: rgba(16,185,129,.12); border: 1px solid rgba(16,185,129,.4); }
        .alert.warn { background: rgba(245,158,11,.12); border: 1px solid rgba(245,158,11,.4); }
        .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; padding: 2px 8px; border-radius: 999px; white-space: nowrap; }
        .badge.ok { color: var(--ok); background: rgba(16,185,129,.12); }
        .badge.warn { color: var(--warn); background: rgba(245,158,11,.12); }
        .badge.fail { color: var(--fail); background: rgba(239,68,68,.12); }
        table.checks { width: 100%; border-collapse: collapse; font-size: 14px; }
        table.checks th { text-align: left; color: var(--muted); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; padding: 14px 8px 6px; }
        table.checks td { padding: 8px; border-top: 1px solid var(--line); vertical-align: top; }
        table.checks td.label { width: 30%; font-weight: 600; }
        table.checks td.state { width: 90px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px; }
        .action { border: 1px solid var(--line); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px; background: #0a0f26; }
        .action.primary { border-color: rgba(79,70,229,.6); background: linear-gradient(180deg, rgba(79,70,229,.12), #0a0f26); }
        .action h3 { margin: 0; font-size: 15px; }
        .action p { margin: 0; color: var(--muted); font-size: 13px; flex: 1; }
        .group-title { color: var(--muted); font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; margin: 18px 0 10px; }
        pre { margin: 0; padding: 14px; border-radius: 10px; background: #050816; border: 1px solid var(--line); color: #cfd6f6; font: 13px/1.5 ui-monospace, SFMono-Regular, Consolas, monospace; white-space: pre-wrap; word-break: break-word; max-height: 420px; overflow: auto; }
        .step { margin-top: 14px; }
        .step-head { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 6px; font: 13px ui-monospace, Consolas, monospace; color: var(--muted); }
        footer { color: var(--muted); font-size: 12px; text-align: center; margin-top: 32px; }
        .center { max-width: 440px; margin: 10vh auto 0; }
        label { display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; }
    </style>
</head>
<body>
<div class="wrap">
    <header class="top">
        <div class="brand">
            <div class="logo">C</div>
            <div>{{ config('app.name') }}<div class="sub">Deployment console</div></div>
        </div>
        @yield('header-actions')
    </header>
    @yield('content')
    <footer>Every action here is logged to storage/logs/deploy.log and the platform audit log.</footer>
</div>
</body>
</html>
