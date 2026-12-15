import type {ReactNode} from 'react';
import {Easing, interpolate, spring, useCurrentFrame} from 'remotion';
import {C, FONT} from './theme';

export const CLAMP = {
  extrapolateLeft: 'clamp',
  extrapolateRight: 'clamp',
} as const;

export const easeOut = Easing.out(Easing.cubic);

/** Progres 0 -> 1 mulai frame `start` selama `dur` frame. */
export const prog = (frame: number, start: number, dur: number) =>
  interpolate(frame, [start, start + dur], [0, 1], CLAMP);

/** Masuk dari bawah sambil memudar. */
export const rise = (frame: number, start: number, dur = 16, dist = 36) => {
  const p = prog(frame, start, dur);
  const e = easeOut(p);
  return {
    opacity: p,
    transform: `translateY(${(1 - e) * dist}px)`,
  };
};

/** Masuk dengan sedikit membesar (spring). */
export const scaleIn = (frame: number, start: number, fps: number, damping = 16) => {
  const s = spring({
    frame: Math.max(0, frame - start),
    fps,
    config: {damping, mass: 0.6, stiffness: 130},
  });
  return {
    opacity: Math.min(1, s * 1.6),
    transform: `scale(${s})`,
  };
};

/** Garis yang tumbuh dari tengah. */
export const growX = (frame: number, start: number, dur = 18) => ({
  transform: `scaleX(${prog(frame, start, dur)})`,
  transformOrigin: 'center center',
});

/** Format rupiah ala id-ID (tanpa desimal). */
export const rupiah = (n: number) => 'Rp ' + Math.round(n).toLocaleString('id-ID');

/** Angka yang berhitung dari 0 ke `value`. */
export const CountUp = ({
  value,
  start,
  dur = 32,
  format = rupiah,
}: {
  value: number;
  start: number;
  dur?: number;
  format?: (n: number) => string;
}) => {
  const frame = useCurrentFrame();
  return <>{format(value * easeOut(prog(frame, start, dur)))}</>;
};

/** Tanda merek: kotak dengan tiga batang naik. */
export const BrandMark = ({
  size = 44,
  variant = 'dark',
}: {
  size?: number;
  variant?: 'dark' | 'light';
}) => {
  const base = variant === 'light' ? C.white : C.ink;
  const bar = variant === 'light' ? C.ink : C.white;
  return (
    <svg width={size} height={size} viewBox="0 0 48 48" fill="none">
      <rect x="1" y="1" width="46" height="46" rx="13" fill={base} />
      <rect x="12" y="27" width="5.5" height="10" rx="2" fill={bar} />
      <rect x="21.25" y="21" width="5.5" height="16" rx="2" fill={bar} />
      <rect x="30.5" y="13" width="5.5" height="24" rx="2" fill={C.green} />
    </svg>
  );
};

/** Subtitle di bagian bawah frame. */
export const Caption = ({
  text,
  start,
  end,
  color = C.ink,
}: {
  text: string;
  start: number;
  end: number;
  color?: string;
}) => {
  const frame = useCurrentFrame();
  const opacity = interpolate(frame, [start, start + 14, end - 14, end], [0, 1, 1, 0], CLAMP);
  return (
    <div
      style={{
        position: 'absolute',
        left: 0,
        right: 0,
        bottom: 96,
        display: 'flex',
        justifyContent: 'center',
        opacity,
      }}
    >
      <span
        style={{
          fontFamily: FONT,
          fontSize: 28,
          fontWeight: 600,
          letterSpacing: -0.5,
          color,
          textAlign: 'center',
          padding: '0 80px',
        }}
      >
        {text}
      </span>
    </div>
  );
};

/** Judul di area atas adegan aplikasi, mengisi ruang vertikal Reels. */
export const SceneHeading = ({
  eyebrow,
  title,
  start,
}: {
  eyebrow: string;
  title: string;
  start: number;
}) => {
  const frame = useCurrentFrame();
  return (
    <div
      style={{
        position: 'absolute',
        top: 218,
        left: 0,
        right: 0,
        textAlign: 'center',
        padding: '0 70px',
        ...rise(frame, start, 18, 28),
      }}
    >
      <div
        style={{
          fontSize: 24,
          letterSpacing: 5,
          fontWeight: 700,
          color: C.green,
        }}
      >
        {eyebrow}
      </div>
      <div
        style={{
          fontSize: 58,
          fontWeight: 700,
          letterSpacing: -2,
          color: C.ink,
          marginTop: 14,
          lineHeight: 1.15,
        }}
      >
        {title}
      </div>
    </div>
  );
};

/** Barisan teks pendek yang muncul bertahap. */
export const Bullet = ({
  children,
  start,
  tone = 'muted',
}: {
  children: ReactNode;
  start: number;
  tone?: 'muted' | 'green';
}) => {
  const frame = useCurrentFrame();
  return (
    <div
      style={{
        display: 'flex',
        alignItems: 'center',
        gap: 18,
        ...rise(frame, start, 16, 24),
      }}
    >
      <span
        style={{
          width: 12,
          height: 12,
          borderRadius: 3,
          background: tone === 'green' ? C.green : C.faint,
          flexShrink: 0,
        }}
      />
      <span
        style={{
          fontFamily: FONT,
          fontSize: 30,
          fontWeight: 500,
          color: tone === 'green' ? C.onDark : '#D6D6D0',
        }}
      >
        {children}
      </span>
    </div>
  );
};
