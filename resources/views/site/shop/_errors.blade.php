@if ($errors->any())
    <div class="mb-6 rounded-md border border-danger/30 bg-danger/5 px-4 py-3 text-[15px] text-danger" role="alert">
        <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif
