@php
    $onLanding = request()->routeIs('landing');
    $anchor = fn (string $section) => $onLanding ? '#'.$section : route('landing').'#'.$section;
@endphp
<div class="lp-footer-band">
    <section class="lp-cta" aria-labelledby="cta-title">
        <div class="lp-shell lp-cta-inner">
            <h2 id="cta-title" class="lp-cta-title">Mulai catatan pertama Anda.</h2>
            <div class="lp-actions lp-cta-actions">
                @auth
                    <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-primary lp-btn-md">Ke Dashboard <x-icon name="arrow-up-right" /></a>
                @else
                    <a href="{{ route('register') }}" class="lp-btn lp-btn-primary lp-btn-md">Buat akun gratis <x-icon name="arrow-up-right" /></a>
                    <a href="{{ route('login') }}" class="lp-btn lp-btn-ghost lp-btn-md">Masuk</a>
                @endauth
            </div>
        </div>
    </section>

    <footer class="lp-footer">
        <div class="lp-shell">
            <div class="lp-footer-grid">
                <div class="lp-footer-brand">
                    <div class="lp-footer-brandline">
                        <span class="lp-footer-mark">@include('partials.logo-mark')</span>
                        <span class="lp-footer-name">{{ $appName }}</span>
                        <span class="lp-version">v{{ $version }}</span>
                    </div>
                </div>

                <p class="lp-footer-copy">
                    © {{ now()->year }} Made with <span class="lp-heart" aria-hidden="true">♥</span> by
                    <a href="https://reloop.id" target="_blank" rel="noopener noreferrer">ReLoop Lab</a>.
                </p>

                <div class="lp-footer-group lp-footer-info">
                    <h3>Informasi</h3>
                    <ul>
                        <li><a href="{{ $anchor('faq') }}">FAQ</a></li>
                        <li><a href="{{ route('privacy') }}">Kebijakan Privasi</a></li>
                        <li><a href="{{ route('terms') }}">Ketentuan Layanan</a></li>
                    </ul>
                </div>

                <div class="lp-footer-group lp-footer-services">
                    <h3>Layanan ReLoop</h3>
                    <ul>
                        <li><a href="https://pdf.reloop.id" target="_blank" rel="noopener noreferrer">PDF Editor</a></li>
                        <li><a href="https://learn.reloop.id" target="_blank" rel="noopener noreferrer">Learn</a></li>
                        <li><a href="https://drop.reloop.id" target="_blank" rel="noopener noreferrer">File Drop</a></li>
                    </ul>
                </div>

                <div class="lp-footer-social">
                    <h3>Media sosial</h3>
                    <ul class="lp-social-list">
                        <li>
                            <a href="https://www.instagram.com/relooplab" target="_blank" rel="noopener noreferrer" aria-label="Instagram ReLoop Lab (tab baru)">
                                <x-icon name="instagram" /><span>Instagram</span>
                            </a>
                        </li>
                        <li>
                            <a href="https://www.linkedin.com/company/relooplab" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn ReLoop Lab (tab baru)">
                                <x-icon name="linkedin" /><span>LinkedIn</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </footer>
</div>
