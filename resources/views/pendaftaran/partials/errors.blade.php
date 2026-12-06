{{-- Validation summary shared by all registration steps --}}
@if($errors->any())
<div class="bd-alert bd-alert-error" style="margin-bottom:1.5rem;">
    <strong>Mohon periksa kembali:</strong>
    <ul>
        @foreach($errors->all() as $e)
        <li>{{ $e }}</li>
        @endforeach
    </ul>
</div>
@endif
