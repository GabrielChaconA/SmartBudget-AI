<script setup lang="ts">
import { computed } from 'vue'
import { graphic, use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'
import { LineChart } from 'echarts/charts'
import { GridComponent, TooltipComponent } from 'echarts/components'
import VChart from 'vue-echarts'
import { useMoney } from '@/composables/useMoney'
import { useTheme } from '@/composables/useTheme'
import type { Point } from '@/lib/history'

use([CanvasRenderer, LineChart, GridComponent, TooltipComponent])

/** `banner`: línea blanca sin ejes, para el fondo verde. */
const props = defineProps<{ points: Point[]; banner?: boolean; hidden?: boolean; label: string }>()

const { convert, money, currency, shortDate } = useMoney()
const { isDark } = useTheme()

const option = computed(() => {
  const line = props.banner ? '#ffffff' : isDark.value ? '#22c55e' : '#15803d'
  const text = isDark.value ? '#a1a1aa' : '#5f5f68'
  const grid = isDark.value ? '#262626' : '#e4e4e7'
  const surface = props.banner ? '#16a34a' : isDark.value ? '#141414' : '#ffffff'
  const compact = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 })

  return {
    textStyle: { fontFamily: 'Geist Variable, sans-serif' },
    animationDuration: 500,
    grid: props.banner
      ? { top: 12, right: 8, bottom: 8, left: 8 }
      : { top: 12, right: 16, bottom: 28, left: 52 },
    tooltip: {
      show: !props.hidden,
      trigger: 'axis',
      confine: true,
      backgroundColor: isDark.value || props.banner ? '#0a0a0a' : '#ffffff',
      borderColor: isDark.value || props.banner ? '#303030' : '#e4e4e7',
      padding: [8, 12],
      axisPointer: { type: 'line', lineStyle: { color: props.banner ? 'rgba(255,255,255,.7)' : text, type: 'solid' } },
      textStyle: { fontSize: 12, color: isDark.value || props.banner ? '#a1a1aa' : '#5f5f68' },
      formatter: (params: any) => {
        const [time, value] = props.points[params[0].dataIndex]
        const strong = isDark.value || props.banner ? '#ffffff' : '#0a0a0a'
        return `${shortDate(time)}<br/><b style="font-size:14px;color:${strong}">${money(value)}</b> ${currency.value}`
      },
    },
    xAxis: {
      type: 'time',
      show: !props.banner,
      axisLine: { lineStyle: { color: grid } },
      axisTick: { show: false },
      splitLine: { show: false },
      axisLabel: {
        color: text, hideOverlap: true, showMinLabel: false, showMaxLabel: false,
        formatter: (v: number) => shortDate(v).replace(/,? (de )?\d{4}$/, ''),
      },
    },
    yAxis: {
      type: 'value',
      scale: true,
      show: !props.banner,
      splitNumber: 4,
      axisLabel: { color: text, formatter: (v: number) => (props.hidden ? '••' : `$${compact.format(v)}`) },
      splitLine: { lineStyle: { color: grid } },
    },
    series: [{
      type: 'line',
      data: props.points.map(([t, v]) => [t, convert(v)]),
      showSymbol: false,
      symbol: 'circle',
      symbolSize: 10,
      itemStyle: { color: line, borderColor: surface, borderWidth: 2 },
      lineStyle: { color: line, width: props.banner ? 2.5 : 2, cap: 'round', join: 'round' },
      areaStyle: {
        color: new graphic.LinearGradient(0, 0, 0, 1, [
          { offset: 0, color: `${line}${props.banner ? '4d' : '33'}` },
          { offset: 1, color: `${line}00` },
        ]),
      },
    }],
  }
})
</script>

<template>
  <div role="img" :aria-label="label" class="size-full">
    <VChart :option="option" autoresize class="size-full" />
  </div>
</template>
