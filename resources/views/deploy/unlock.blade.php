@extends('deploy.layout')

@section('content')
    <div class="center">
        <div class="card">
            <h2>Unlock the deployment console</h2>
            <p class="lead">Enter the deployment key (CRM_DEPLOY_KEY in the server's .env file).</p>

            @if ($lockedOut)
                <div class="alert fail" role="alert">Too many wrong keys from this network. Try again in {{ config('crm.deploy.lockout_minutes', 15) }} minutes.</div>
            @elseif ($error)
                <div class="alert fail" role="alert">That key is not correct. {{ $attemptsLeft }} {{ \Illuminate\Support\Str::plural('attempt', $attemptsLeft) }} left before a {{ config('crm.deploy.lockout_minutes', 15) }}-minute lockout.</div>
            @endif

            <form method="POST" action="{{ route('deploy.unlock') }}" autocomplete="off">
                <label for="key">Deployment key</label>
                <input id="key" name="key" type="password" required autofocus @disabled($lockedOut)>
                <div style="margin-top:16px">
                    <button class="btn" type="submit" style="width:100%" @disabled($lockedOut)>Unlock for {{ config('crm.deploy.unlock_minutes', 30) }} minutes</button>
                </div>
            </form>
        </div>
    </div>
@endsection
