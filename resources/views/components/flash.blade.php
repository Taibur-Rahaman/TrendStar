@if (session('status'))
    <div class="flash" role="status"><div>{{ session('status') }}</div></div>
@endif
@if (session('error'))
    <div class="flash" role="alert"><div class="err">{{ session('error') }}</div></div>
@endif
