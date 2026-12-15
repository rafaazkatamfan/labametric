import {loadFont} from '@remotion/google-fonts/PlusJakartaSans';

// Ukuran Instagram Reels.
export const FPS = 30;
export const WIDTH = 1080;
export const HEIGHT = 1920;

// Font yang sama dengan design system aplikasi.
export const FONT = loadFont().fontFamily;

// Token warna hasil adaptasi dari assets/css/style.css (:root).
export const C = {
  ink: '#101010',
  inkAlt: '#151515',
  inkSoft: '#2B2B28',
  paper: '#F7F7F5',
  white: '#FFFFFF',
  chrome: '#F3F3F0',
  line: '#E6E6E2',
  text: '#101010',
  body: '#2B2B28',
  muted: '#6B6B65',
  faint: '#8C8C86',
  onDark: '#B5B5AE',
  green: '#2E9E6B',
  greenSoft: '#EAF6F0',
  red: '#E5484D',
  redSoft: '#FDECEC',
  primaryLight: '#F2F2EF',
  lime: '#C9F16E',
  salmon: '#FBBFA7',
  sky: '#A9CDF6',
  pink: '#F8ABD6',
  mint: '#9FE7D0',
  chartPurple: '#E9ECFB',
} as const;

// Teks alamat di mockup browser. Ubah bila domain produksi sudah tersedia.
export const SITE_URL = 'labametric.id';

// Tujuan QR code di adegan akhir: repo GitHub aplikasi LabaMetric.
export const APP_REPO_URL = 'https://github.com/rafaazkatamfan/labametric';
