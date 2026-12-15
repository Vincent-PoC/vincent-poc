import { BarChart, LineChart, MapChart } from 'echarts/charts'
import { GraphicComponent, GridComponent, LegendComponent, MarkLineComponent, TooltipComponent, VisualMapComponent } from 'echarts/components'
import { use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'

// Register only the ECharts parts the dashboard uses, to keep the bundle small.
export default defineNuxtPlugin(() => {
  use([BarChart, LineChart, MapChart, GraphicComponent, GridComponent, LegendComponent, MarkLineComponent, TooltipComponent, VisualMapComponent, CanvasRenderer])
})
