// Livewire (and Alpine, bundled inside it) is injected by @fluxScripts in the
// Blade layout, so this entrypoint stays intentionally small.

import Chart from 'chart.js/auto';

// Exposed globally so Volt @script blocks (which run after Livewire/Alpine boot)
// can render charts without importing the bundle themselves.
window.Chart = Chart;
