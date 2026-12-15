import {AbsoluteFill, useCurrentFrame} from 'remotion';
import {Subtitles} from '../components/Subtitles';
import {Bullet, rise} from '../lib';
import {C, FONT} from '../theme';

export const Problem = () => {
  const frame = useCurrentFrame();

  return (
    <AbsoluteFill style={{backgroundColor: C.inkAlt, fontFamily: FONT}}>
      <Subtitles scene="problem" bottom={130} onDark />
      <AbsoluteFill style={{justifyContent: 'center', padding: '0 96px'}}>
        <div
          style={{
            fontSize: 22,
            letterSpacing: 5,
            color: C.green,
            fontWeight: 600,
            ...rise(frame, 6),
          }}
        >
          MASALAHNYA
        </div>
        <div
          style={{
            fontSize: 78,
            fontWeight: 700,
            color: C.white,
            lineHeight: 1.1,
            letterSpacing: -3,
            marginTop: 22,
            ...rise(frame, 14),
          }}
        >
          Catatan keuangan
          <br />
          masih berantakan?
        </div>
        <div style={{display: 'flex', flexDirection: 'column', gap: 22, marginTop: 52}}>
          <Bullet start={54}>Uang masuk &amp; keluar tercampur</Bullet>
          <Bullet start={74}>Laba baru dihitung di akhir bulan</Bullet>
          <Bullet start={94}>Waktu habis untuk rekap manual</Bullet>
        </div>
        <div
          style={{
            fontSize: 30,
            color: C.green,
            fontWeight: 600,
            marginTop: 56,
            ...rise(frame, 132, 18, 24),
          }}
        >
          LabaMetric merapikan semuanya.
        </div>
      </AbsoluteFill>
    </AbsoluteFill>
  );
};
