/**
 * Chart colours, from the dataviz reference palette. AC is categorical slot 1
 * (blue), DC slot 2 (orange); validated for colour-vision deficiency in both
 * modes. Orange is under 3:1 on white, so every chart also has a legend and a
 * table view. Text never takes a series colour.
 */
export interface ChartTheme {
  surface: string
  text: string
  muted: string
  grid: string
  axis: string
  ac: string
  dc: string
  /** Sequential blue ramp for the map, low → high. Flipped in dark mode so "near zero" recedes into the surface. */
  sequential: string[]
}

export const LIGHT: ChartTheme = {
  surface: '#ffffff',
  text: '#191919',
  muted: '#666666',
  grid: '#e7e7e7',
  axis: '#c2c2c2',
  ac: '#257de0',
  dc: '#f47230',
  sequential: ['#cce3fd', '#84b9f3', '#338ced', '#1b64be', '#0e3d7e'],
}

export const DARK: ChartTheme = {
  surface: '#0f172a', // Nuxt UI card background in dark mode (slate-900)
  text: '#efefef',
  muted: '#9c9c9c',
  grid: '#303030',
  axis: '#474747',
  ac: '#338ced',
  dc: '#e76624',
  sequential: ['#0e3d7e', '#1757ac', '#257de0', '#6aabf1', '#cce3fd'],
}
