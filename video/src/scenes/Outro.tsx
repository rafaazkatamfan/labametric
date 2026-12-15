import {AbsoluteFill, Img, interpolate, staticFile, useCurrentFrame, useVideoConfig} from 'remotion';
import {Subtitles} from '../components/Subtitles';
import {BrandMark, CLAMP, growX, rise, scaleIn} from '../lib';
import {C, FONT, SITE_URL} from '../theme';

export const Outro = () => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const out = interpolate(frame, [235, 270], [1, 0], CLAMP);

  return (
    <AbsoluteFill style={{backgroundColor: C.ink, fontFamily: FONT, opacity: out}}>
      <Subtitles scene="outro" bottom={110} onDark />
      <AbsoluteFill
        style={{
          justifyContent: 'center',
          alignItems: 'center',
          flexDirection: 'column',
          padding: '0 80px',
          textAlign: 'center',
        }}
      >
        <div style={scaleIn(frame, 6, fps)}>
          <BrandMark size={110} variant="light" />
        </div>
        <div
          style={{
            fontSize: 22,
            letterSpacing: 6,
            color: C.faint,
            fontWeight: 600,
            marginTop: 36,
            ...rise(frame, 18),
          }}
        >
          LABAMETRIC
        </div>
        <div
          style={{
            fontSize: 82,
            fontWeight: 700,
            letterSpacing: -3.5,
            color: C.white,
            lineHeight: 1.12,
            marginTop: 18,
            ...rise(frame, 26),
          }}
        >
          Mulai lebih paham
          <br />
          kondisi usaha kamu.
        </div>
        <div
          style={{
            width: 120,
            height: 3,
            background: C.green,
            marginTop: 32,
            ...growX(frame, 56, 18),
          }}
        />
        <div
          style={{
            fontSize: 32,
            color: C.onDark,
            marginTop: 32,
            lineHeight: 1.4,
            ...rise(frame, 62),
          }}
        >
          Catat transaksi, lihat hasilnya,
          <br />
          dan kelola usaha dengan lebih tenang.
        </div>
        <div
          style={{
            marginTop: 52,
            background: C.white,
            color: C.ink,
            fontSize: 24,
            fontWeight: 700,
            borderRadius: 999,
            padding: '18px 42px',
            ...rise(frame, 88, 18, 28),
          }}
        >
          Mulai Kelola Usaha
        </div>
        <div
          style={{
            marginTop: 40,
            fontSize: 22,
            color: C.faint,
            letterSpacing: 2,
            ...rise(frame, 108),
          }}
        >
          {SITE_URL}
        </div>
        <div style={{marginTop: 32, ...rise(frame, 128, 18, 24)}}>
          <Img
            src={staticFile('qr-app.png')}
            style={{
              width: 210,
              height: 210,
              borderRadius: 12,
              background: C.white,
              padding: 10,
            }}
          />
        </div>
        <div
          style={{
            marginTop: 12,
            fontSize: 18,
            fontWeight: 600,
            color: C.onDark,
            ...rise(frame, 136),
          }}
        >
          Scan untuk buka repo aplikasi
        </div>
      </AbsoluteFill>
    </AbsoluteFill>
  );
};
