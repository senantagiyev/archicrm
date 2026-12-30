{{-- Giriş səhifələrinin sol tərəfi: çərçivəli çertyoj — CAD kursoru + eskiz → render açılışı --}}
<div class="login-art" aria-hidden="true">
    <i class="plus plus--tl"></i><i class="plus plus--tr"></i><i class="plus plus--bl"></i><i class="plus plus--br"></i>
    <span class="coord coord--tl mono-xs">ARCHI / Portal</span>
    <span class="coord coord--tr mono-xs">[0,0]</span>
    <span class="coord coord--bl mono-xs">M 1:100</span>
    <span class="coord coord--br mono-xs">A · B · C · D</span>
    <div class="login-draw cad" data-cad data-cursor="hidden" data-login-draw>
        <x-public.building id="login" class="login-bldg" :hotspots="true" />
        <div class="cad-ui">
            <i class="cad-x"></i><i class="cad-y"></i>
            <span class="cad-read mono-xs" data-cad-read>X:0000 Y:0000</span>
            <div class="cad-sel" data-cad-sel></div>
            <div class="cad-card" data-cad-card><span class="mono-xs" data-cad-dims></span></div>
        </div>
    </div>
</div>
