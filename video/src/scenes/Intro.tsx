import {AbsoluteFill, interpolate, useCurrentFrame, useVideoConfig} from 'remotion';
import {Subtitles} from '../components/Subtitles';
import {BrandMark, CLAMP, growX, prog, rise, scaleIn} from '../lib';
import {C, FONT} from '../theme';

const BgBars = () => {
  const frame = useCurrentFrame();
  const data = [0.32, 0.46, 0.38, 0.62, 0.5, 0.78, 0.6, 0.7];
  return (
    <div
      style={{
        position: 'absolute',
        inset: 0,
        display: 'flex',
        alignItems: 'flex-end',
        gap: 26,
        padding: '0 90px',
        opacity: 0.055,
      }}
    >
      {data.map((h, i) => (
        <div
          key={i}
          style={{
            flex: 1,
            height: `${h * 68}%`,
            background: C.white,
            borderRadius: '12px 12px 0 0',
            transform: `scaleY(${0.3 + 0.7 * prog(frame, i * 5, 30)})`,
            transformOrigin: 'bottom',
          }}
        />
      ))}
    </div>
  );
};

export const Intro = () => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const opacity = interpolate(frame, [0, 14], [0, 1], CLAMP);

  return (
    <AbsoluteFill style={{backgroundColor: C.ink, fontFamily: FONT, opacity}}>
      <BgBars />
      <Subtitles scene="intro" bottom={130} onDark />
      <AbsoluteFill
        style={{
          justifyContent: 'center',
          alignItems: 'center',
          flexDirection: 'column',
          padding: '0 70px',
          textAlign: 'center',
        }}
      >
        <div style={scaleIn(frame, 4, fps)}>
          <BrandMark size={92} variant="light" />
        </div>
        <div
          style={{
            fontSize: 22,
            letterSpacing: 6,
            color: C.faint,
            fontWeight: 600,
            marginTop: 34,
            ...rise(frame, 14),
          }}
        >
          APLIKASI KEUANGAN UMKM
        </div>
        <div
          style={{
            fontSize: 104,
            fontWeight: 700,
            letterSpacing: -5,
            color: C.white,
            marginTop: 12,
            lineHeight: 1.05,
            ...rise(frame, 20),
          }}
        >
          LabaMetric
        </div>
        <div
          style={{
            width: 120,
            height: 3,
            background: C.green,
            marginTop: 30,
            ...growX(frame, 34, 18),
          }}
        />
        <div
          style={{
            fontSize: 40,
            color: C.onDark,
            marginTop: 30,
            lineHeight: 1.35,
            ...rise(frame, 40),
          }}
        >
          Kelola usaha,
          <br />
          tahu ke mana uang pergi.
        </div>
      </AbsoluteFill>
    </AbsoluteFill>
  );
};
