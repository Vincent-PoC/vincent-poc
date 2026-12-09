import { BarChart, LineChart } from 'echarts/charts'
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components'
import { use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'

// Register only the ECharts parts the dashboard uses, to keep the bundle small.
export default defineNuxtPlugin(() => {
  use([BarChart, LineChart, GridComponent, LegendComponent, TooltipComponent, CanvasRenderer])
})
