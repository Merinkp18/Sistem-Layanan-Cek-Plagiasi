@props(['target'])

<button
    class="mobile-sidebar-toggle"
    type="button"
    aria-controls="{{ $target }}"
    aria-expanded="false"
    aria-label="Buka menu navigasi"
    data-sidebar-toggle
>
    <span class="mobile-sidebar-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span>
</button>
