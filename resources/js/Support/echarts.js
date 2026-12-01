import { BarChart, GaugeChart, LineChart } from 'echarts/charts';
import {
    GridComponent,
    LegendComponent,
    MarkLineComponent,
    TooltipComponent,
} from 'echarts/components';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';

use([
    BarChart,
    GaugeChart,
    LineChart,
    GridComponent,
    LegendComponent,
    MarkLineComponent,
    TooltipComponent,
    CanvasRenderer,
]);

/**
 * Tooltip dashboard satu layar: `confine` menahan tooltip di dalam area chart
 * supaya tidak terpotong panel `overflow-hidden` (mis. panel RQC/TQC yang
 * sempit), dan latar solid mencegah label chart tembus di belakang tooltip.
 */
export function chartTooltip(options = {}) {
    return {
        confine: true,
        backgroundColor: 'rgba(255, 255, 255, 0.98)',
        borderColor: '#cbd5e1',
        borderWidth: 1,
        padding: [6, 9],
        textStyle: { color: '#0f172a', fontSize: 11, lineHeight: 17 },
        extraCssText:
            'z-index: 20; border-radius: 6px; box-shadow: 0 6px 18px rgba(15, 23, 42, 0.18);',
        ...options,
    };
}
