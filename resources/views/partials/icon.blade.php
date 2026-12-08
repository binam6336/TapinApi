<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  @switch($icon)
    @case('home') <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/> @break
    @case('postal') <path d="M12 3 3.8 7.5v9L12 21l8.2-4.5v-9L12 3Z M3.8 7.5 12 12l8.2-4.5M12 12v9 M8 5.2l8.1 4.5"/> @break
    @case('woocommerce') <path d="M4.6 9h14.8l1 11.5H3.6L4.6 9Z M8.7 9V6.4a3.3 3.3 0 0 1 6.6 0V9"/> @break
    @case('financial') <rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M8 16v-3m4 3V8m4 8v-5"/> @break
    @case('assistant') <path d="M13 3c.4 4.5 2.5 6.6 7 7-4.5.4-6.6 2.5-7 7-.4-4.5-2.5-6.6-7-7 4.5-.4 6.6-2.5 7-7ZM6 14c.2 2.6 1.4 3.8 4 4-2.6.2-3.8 1.4-4 4-.2-2.6-1.4-3.8-4-4 2.6-.2 3.8-1.4 4-4Z"/> @break
    @case('connections') <path d="m9.5 14.5 5-5m-6.7 3.2-1.6 1.6a3 3 0 0 0 4.2 4.2l3.3-3.3a3 3 0 0 0 0-4.2m2.5.3 1.6-1.6a3 3 0 0 0-4.2-4.2l-3.3 3.3a3 3 0 0 0 0 4.2"/> @break
    @case('settings') <path d="M4 7h8m4 0h4M4 17h4m4 0h8"/><circle cx="14" cy="7" r="2"/><circle cx="10" cy="17" r="2"/> @break
    @case('logout') <path d="M10 4H5v16h5m5-12 4 4-4 4m-5-4h9"/> @break
    @case('arrow') <path d="M19 12H5m6-6-6 6 6 6"/> @break
  @endswitch
</svg>
