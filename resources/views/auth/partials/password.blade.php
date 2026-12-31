{{-- Isian kata sandi dengan tombol tampilkan/sembunyikan.
     Wajib: $id, $label, $placeholder, $autocomplete. Opsional: $help, $minlength. --}}
<div class="auth-field">
    <label for="{{ $id }}">{{ $label }}</label>
    <div class="auth-control">
        <input type="password" name="{{ $id }}" id="{{ $id }}" required autocomplete="{{ $autocomplete }}"
            placeholder="{{ $placeholder }}" class="auth-input"
            @isset($minlength) minlength="{{ $minlength }}" @endisset
            @isset($help) aria-describedby="{{ $id }}-help" @endisset>
        <button type="button" class="auth-reveal" data-reveal="{{ $id }}" aria-pressed="false" aria-controls="{{ $id }}"
            aria-label="Tampilkan {{ mb_strtolower($label) }}">
            <x-icon name="eye-off" class="auth-reveal-off" />
            <x-icon name="eye" class="auth-reveal-on" />
        </button>
    </div>
    @isset($help)
        <p class="auth-help" id="{{ $id }}-help">{{ $help }}</p>
    @endisset
</div>
