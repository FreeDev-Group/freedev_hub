{{--
    Chart.js chart (see resources/js/charts.js).
    <x-ui.chart :config="['type' => 'line', 'labels' => [...], 'datasets' => [['label' => 'Score', 'data' => [...]]], 'max' => 100]" :label="__('Score evolution')" />
--}}
@props(['config', 'label', 'height' => 'h-56'])

<div {{ $attributes->class([$height, 'relative']) }} x-data="hubChart(@js($config))" wire:ignore>
    <canvas x-ref="canvas" role="img" aria-label="{{ $label }}"></canvas>
</div>
