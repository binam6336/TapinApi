<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  @switch($icon)
    @case('home') <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/> @break
    @case('postal') <path d="M12 3 3.8 7.5v9L12 21l8.2-4.5v-9L12 3Z M3.8 7.5 12 12l8.2-4.5M12 12v9 M8 5.2l8.1 4.5"/> @break
    @case('mixin') <rect x="3.5" y="3.5" width="17" height="17" rx="4"/><path d="M7.5 16v-8l4.5 5 4.5-5v8"/> @break
    @case('woocommerce') <path d="M4.6 9h14.8l1 11.5H3.6L4.6 9Z M8.7 9V6.4a3.3 3.3 0 0 1 6.6 0V9"/> @break
    @case('financial') <rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M8 16v-3m4 3V8m4 8v-5"/> @break
    @case('wallet') <path d="M20 8H6a3 3 0 0 1 0-6h10a2 2 0 0 1 2 2v1M3 5v13a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-3m0-7V7a2 2 0 0 0-2-2H6m15 6h-5a2 2 0 0 0 0 4h5Z"/> @break
    @case('users') <circle cx="9" cy="8" r="3"/><path d="M3 19v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2M16 5a3 3 0 0 1 0 6m5 8v-2a4 4 0 0 0-3-3.9"/> @break
    @case('connections') <path d="m9.5 14.5 5-5m-6.7 3.2-1.6 1.6a3 3 0 0 0 4.2 4.2l3.3-3.3a3 3 0 0 0 0-4.2m2.5.3 1.6-1.6a3 3 0 0 0-4.2-4.2l-3.3 3.3a3 3 0 0 0 0 4.2"/> @break
    @case('settings') <path d="M4 7h8m4 0h4M4 17h4m4 0h8"/><circle cx="14" cy="7" r="2"/><circle cx="10" cy="17" r="2"/> @break
    @case('logout') <path d="M10 4H5v16h5m5-12 4 4-4 4m-5-4h9"/> @break
    @case('arrow') <path d="M19 12H5m6-6-6 6 6 6"/> @break
  @endswitch
</svg>
