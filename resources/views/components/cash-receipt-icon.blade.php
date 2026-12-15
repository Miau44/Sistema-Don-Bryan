@props(['name'])
<svg {{ $attributes->merge(['class' => 'receipt-icon', 'viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '1.75', 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true']) }}>
    @switch($name)
        @case('document')<path d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M14 3v5h5M9 13h7M9 17h7"/>@break
        @case('edit')<path d="m15 5 4 4M4 20l4.2-.8L19 8.4a2.1 2.1 0 0 0-3-3L5.2 16.2 4 20Z"/>@break
        @case('printer')<path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M7 14h10v7H7zM17 11h.01"/>@break
        @case('download')<path d="M12 3v12M7 10l5 5 5-5M5 18v3h14v-3"/>@break
        @case('bars')<path d="m3 9 4-5h10l4 5-4 5H7L3 9Z"/><path d="M7 9h10M6 17l2 3h8l2-3M12 4v5"/>@break
        @case('verified')<path d="M6 3h9l5 5v4M14 3v5h6M8 13h5M8 17h3"/><path d="m15 18 2 2 4-5"/>@break
        @case('code')<path d="M8 4v16M16 4v16M4 9h16M4 15h16"/>@break
        @case('user')<circle cx="12" cy="8" r="3.5"/><path d="M5 21v-1a7 7 0 0 1 14 0v1"/>@break
        @case('branch')<path d="M4 21V5h16v16M8 9h2M14 9h2M8 13h2M14 13h2M10 21v-4h4v4"/>@break
        @case('weight')<path d="M12 4v3M5 21h14l-2-11H7L5 21Z"/><path d="M9 10a3 3 0 0 1 6 0M12 13l2-2"/>@break
        @case('coins')<ellipse cx="9" cy="6" rx="6" ry="3"/><path d="M3 6v4c0 1.7 2.7 3 6 3 .8 0 1.5-.1 2.2-.2M3 10v4c0 1.7 2.7 3 6 3M15 12c3.3 0 6 1.3 6 3s-2.7 3-6 3-6-1.3-6-3 2.7-3 6-3Z"/><path d="M9 15v3c0 1.7 2.7 3 6 3s6-1.3 6-3v-3"/>@break
        @case('plus')<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>@break
        @case('check')<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>@break
        @case('info')<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>@break
        @case('wallet')<path d="M4 6.5A2.5 2.5 0 0 1 6.5 4H20v16H6.5A2.5 2.5 0 0 1 4 17.5v-11Z"/><path d="M4 7h16M15 13h5M16 13v.01"/>@break
        @case('pending')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
        @case('movement')<path d="M4 7h15l-3-3M20 17H5l3 3"/>@break
        @case('calendar')<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01"/>@break
        @case('pin')<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>@break
        @case('scale')<path d="M12 3v18M5 6h14M5 6l-3 7h6L5 6ZM19 6l-3 7h6l-3-7ZM7 21h10"/>@break
        @case('hand-coins')<path d="M3 13h5l2 2h5a2 2 0 0 1 0 4H8l-5-2"/><circle cx="16" cy="7" r="3"/><path d="M16 2v2M16 10v2M21 7h-2M13 7h-2"/>@break
        @case('card')<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>@break
        @case('history')<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>@break
        @case('receipt')<path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Z"/><path d="M8 8h8M8 12h8M8 16h4"/>@break
        @case('print-small')<path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M7 14h10v7H7z"/>@break
    @endswitch
</svg>
