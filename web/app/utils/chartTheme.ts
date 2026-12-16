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
  /**
   * One-hue sequential ramps for the map, low → high, one per metric. Flipped in
   * dark mode so "near zero" recedes into the surface. Each passes the dataviz
   * validator's one-hue, monotone-lightness and step-gap checks in its mode; the
   * low end is meant to fade into the surface (sequential, not ordinal).
   */
  ramps: Record<RampHue, string[]>
  /**
   * Categorical slots 1–5 in fixed order (one per named licence holder) and a
   * neutral for "Other": blue, orange, teal, crimson, purple. Slots 1–2 are
   * the AC/DC pair; 3–5 were chosen so that every pair, not only neighbours,
   * stays apart under red- and green-weak vision (validator `--pairs all`:
   * worst CVD ΔE 12.2 light / 11.5 dark, normal vision 20.0 / 19.6), since a
   * reader matches legend swatches to segments anywhere in the bar. The
   * neutral is meant to read as grey. Slots under 3:1 on the surface carry
   * direct labels and a table.
   */
  categorical: string[]
  other: string
}

export type RampHue = 'violet' | 'blue' | 'orange' | 'green' | 'aqua' | 'magenta'

export const LIGHT: ChartTheme = {
  surface: '#ffffff',
  text: '#191919',
  muted: '#666666',
  grid: '#e7e7e7',
  axis: '#c2c2c2',
  ac: '#257de0',
  dc: '#f47230',
  ramps: {
    violet: ['#e4dffb', '#b9acf3', '#8b75ea', '#6a4ce2', '#3f2a99'],
    blue: ['#cce3fd', '#84b9f3', '#338ced', '#1b64be', '#0e3d7e'],
    orange: ['#fde3d4', '#f9b38c', '#f47230', '#c4521b', '#7f3110'],
    green: ['#d3f0d8', '#8fd69c', '#3fae52', '#008a17', '#00520e'],
    aqua: ['#ccf1e9', '#7fdcc8', '#00b894', '#00876c', '#005443'],
    magenta: ['#fbe0eb', '#f4a9c8', '#e2639a', '#c13a76', '#7d1f4a'],
  },
  categorical: ['#257de0', '#f47230', '#23b189', '#990a39', '#6331a0'],
  other: '#c4c4c4', // light, so "Other" reads as the rest and the named holders stand out
}

export const DARK: ChartTheme = {
  surface: '#1e293b', // card background in dark mode (slate-800, assets/css/main.css)
  text: '#efefef',
  muted: '#9c9c9c',
  grid: '#303030',
  axis: '#474747',
  ac: '#338ced',
  dc: '#e76624',
  ramps: {
    violet: ['#2c1d6b', '#4a33a8', '#6a4ce2', '#9887ef', '#d9d2fa'],
    blue: ['#0e3d7e', '#1757ac', '#257de0', '#6aabf1', '#cce3fd'],
    orange: ['#5c2408', '#a3431a', '#e76624', '#f59a6a', '#fcd9c4'],
    green: ['#063d0f', '#06701a', '#0aac23', '#6fd282', '#cdf0d4'],
    aqua: ['#003d32', '#006e5a', '#00a888', '#5fd4bb', '#c7f0e6'],
    magenta: ['#5a1430', '#962553', '#e24d8b', '#ef8db6', '#fad6e5'],
  },
  categorical: ['#338ced', '#e76624', '#29b58c', '#aa2446', '#7141b0'],
  other: '#4a5568', // recessive on the dark surface for the same reason
}
