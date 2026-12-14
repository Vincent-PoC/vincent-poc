// Chart → PNG with its title, description and source line, so a downloaded
// image still says what it shows and where the numbers come from.

export interface ChartImageText {
  title: string
  description?: string
  caption: string
}

export interface ChartImageColours {
  surface: string
  text: string
  muted: string
}

/** "Charging units by state" → "evcs-charging-units-by-state-2026-12-13.png" */
export function chartFileName(title: string, date = new Date(), extension = 'png'): string {
  const slug = title.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60)
  return `evcs-${slug || 'chart'}-${date.toISOString().slice(0, 10)}.${extension}`
}

/** Splits text into lines no wider than maxWidth, as measure() reports widths. */
export function wrapText(text: string, maxWidth: number, measure: (s: string) => number): string[] {
  const lines: string[] = []
  let line = ''
  for (const word of text.split(/\s+/).filter(Boolean)) {
    const next = line ? `${line} ${word}` : word
    if (line && measure(next) > maxWidth) {
      lines.push(line)
      line = word
    }
    else {
      line = next
    }
  }
  if (line) lines.push(line)
  return lines
}

const FONT = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'
const PAD = 24

function loadImage(src: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.onload = () => resolve(img)
    img.onerror = reject
    img.src = src
  })
}

/**
 * Draws the text around the chart image (a data URL from ECharts' getDataURL
 * at pixelRatio) and returns the PNG as a data URL. width and height are the
 * chart's size in CSS pixels.
 */
export async function composeChartImage(chartUrl: string, width: number, height: number, text: ChartImageText, colours: ChartImageColours, pixelRatio = 2): Promise<string> {
  const chart = await loadImage(chartUrl)
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')!
  const inner = width
  const outer = width + PAD * 2

  const block = (font: string, value: string | undefined) => {
    ctx.font = font
    return value ? wrapText(value, inner, s => ctx.measureText(s).width) : []
  }
  const titleFont = `600 16px ${FONT}`
  const bodyFont = `13px ${FONT}`
  const captionFont = `12px ${FONT}`
  const titleLines = block(titleFont, text.title)
  const descLines = block(bodyFont, text.description)
  const captionLines = block(captionFont, text.caption)
  const headerHeight = titleLines.length * 22 + descLines.length * 18
  const total = PAD + headerHeight + 16 + height + 16 + captionLines.length * 16 + PAD

  canvas.width = outer * pixelRatio
  canvas.height = total * pixelRatio
  ctx.scale(pixelRatio, pixelRatio)
  ctx.fillStyle = colours.surface
  ctx.fillRect(0, 0, outer, total)
  ctx.textBaseline = 'top'

  let y = PAD
  const draw = (lines: string[], font: string, colour: string, lineHeight: number) => {
    ctx.font = font
    ctx.fillStyle = colour
    for (const line of lines) {
      ctx.fillText(line, PAD, y)
      y += lineHeight
    }
  }
  draw(titleLines, titleFont, colours.text, 22)
  draw(descLines, bodyFont, colours.muted, 18)
  y += 16
  ctx.drawImage(chart, PAD, y, width, height)
  y += height + 16
  draw(captionLines, captionFont, colours.muted, 16)

  return canvas.toDataURL('image/png')
}

/** Starts a download of a data URL or blob URL. */
export function downloadUrl(url: string, fileName: string): void {
  const link = document.createElement('a')
  link.href = url
  link.download = fileName
  link.click()
}
