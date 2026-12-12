@props(['label', 'icon', 'tone' => ''])
<div class="receipt-info-row {{ $tone }}">
    <dt class="receipt-info-label"><x-cash-receipt-icon :name="$icon"/><span>{{ $label }}</span></dt>
    <dd class="receipt-info-value">{{ $slot }}</dd>
</div>
