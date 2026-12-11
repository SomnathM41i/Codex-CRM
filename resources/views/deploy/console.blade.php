@extends('deploy.layout')

@section('header-actions')
    <div style="display:flex;align-items:center;gap:12px">
        <span class="sub">Unlocked until {{ \Illuminate\Support\Carbon::createFromTimestamp($expires)->setTimezone(config('app.timezone'))->format('H:i') }}</span>
        <form method="POST" action="{{ route('deploy.lock') }}">
            <button class="btn ghost" type="submit">Lock</button>
        </form>
    </div>
@endsection

@section('content')
    @if ($result)
        <div class="card" id="result">
            <h2>{{ $result['label'] }}</h2>
            <p class="lead">Ran at {{ $result['at'] }}</p>
            @if ($result['ok'])
                <div class="alert ok" role="status">Finished without errors.</div>
            @else
                <div class="alert fail" role="alert">
                    Stopped at a failed step. Read the output below, fix the cause, then run it again.
                    @if ($result['action'] === 'deploy')
                        The site is still in maintenance mode: use "Turn maintenance off" when it is safe.
                    @endif
                </div>
            @endif
            @foreach ($result['steps'] as $step)
                <div class="step">
                    <div class="step-head">
                        <span>$ {{ $step['command'] }}</span>
                        <span>
                            <span class="badge {{ $step['exit'] === 0 ? 'ok' : 'fail' }}">{{ $step['exit'] === 0 ? 'done' : 'exit '.$step['exit'] }}</span>
                            {{ $step['seconds'] }}s
                        </span>
                    </div>
                    <pre>{{ $step['output'] }}</pre>
                </div>
            @endforeach
        </div>
    @endif

    <div class="card">
        <h2>Actions</h2>
        <p class="lead">Only these commands can be run from here. Nothing deletes data: there is no fresh, reset or rollback.</p>
        @foreach (collect($actions)->groupBy('group', preserveKeys: true) as $group => $items)
            <div class="group-title">{{ $group }}</div>
            <div class="grid">
                @foreach ($items as $name => $action)
                    <form method="POST" action="{{ route('deploy.run', $name) }}" class="action {{ $name === 'deploy' ? 'primary' : '' }}"
                          @if ($action['confirm']) data-confirm="{{ $action['confirm'] }}" @endif>
                        <input type="hidden" name="_deploy_token" value="{{ $token }}">
                        <h3>{{ $action['label'] }}</h3>
                        <p>{{ $action['help'] }}</p>
                        <div><button class="btn {{ in_array($name, ['down'], true) ? 'danger' : '' }}" type="submit">{{ $action['label'] }}</button></div>
                    </form>
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="card">
        <h2>Health checks</h2>
        <p class="lead">Read-only. Fix every red item before going live. <a href="{{ route('deploy.show') }}">Refresh</a></p>
        <table class="checks">
            @foreach ($checks as $section => $rows)
                <tr><th colspan="3">{{ $section }}</th></tr>
                @foreach ($rows as $row)
                    <tr>
                        <td class="label">{{ $row['label'] }}</td>
                        <td class="state"><span class="badge {{ $row['status'] }}">{{ $row['status'] }}</span></td>
                        <td>{{ $row['detail'] }}</td>
                    </tr>
                @endforeach
            @endforeach
        </table>
    </div>

    <div class="card">
        <h2>Cron job</h2>
        <p class="lead">Add this once in your hosting panel (cPanel → Cron Jobs, "Once per minute"). It runs the scheduler, which also works through queued imports, exports and notifications. If your host's PHP command is different (for example /usr/local/bin/php or /opt/cpanel/ea-php82/root/usr/bin/php), use that instead of the PHP path shown.</p>
        @foreach ($cronLines as $line)
            <pre>{{ $line }}</pre>
        @endforeach
    </div>

    <script>
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (! window.confirm(form.dataset.confirm)) { event.preventDefault(); }
            });
        });
        document.querySelectorAll('form.action').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) { return; }
                document.querySelectorAll('form.action button').forEach(function (b) { b.disabled = true; });
                form.querySelector('button').textContent = 'Running… do not close this page';
            });
        });
    </script>
@endsection
