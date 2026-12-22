<x-frame>
<main class="access">
<x-brand/>
<section class="card space-y-4">
<h1>{{ __('Authorize log analysis') }}</h1>
<p><strong>{{ $client->name }}</strong> · {{ auth()->user()->email }}</p>
<p>{{ __('This client can read logs, events, incidents and dashboards across every application you can access. Logs may contain personal data. Approve trusted clients only.') }}</p>
@if(auth()->user()->admin)<p>{{ __('Includes the discovered source inventory for instance administrators.') }}</p>@endif
<code class="break-all">{{ $request->input('redirect_uri') }}</code>
<div class="consent-actions">
@foreach(['deny','approve'] as $choice)
<form action="/oauth/authorize" method="post">@csrf
@if($choice==='deny')@method('DELETE')@endif
<input type="hidden" name="auth_token" value="{{ $authToken }}">
<button class="btn {{ $choice==='approve'?'primary':'' }}">{{ $choice==='approve'?__('Authorize'):__('Deny') }}</button>
</form>
@endforeach
</div>
</section>
</main>
</x-frame>
