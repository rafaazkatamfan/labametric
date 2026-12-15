import {AbsoluteFill, useCurrentFrame} from 'remotion';
import {AppChrome} from '../components/AppChrome';
import {Subtitles} from '../components/Subtitles';
import {Caption, CountUp, SceneHeading, prog, rise, rupiah} from '../lib';
import {C, FONT} from '../theme';

const income = [28, 34, 31, 42, 39, 48];
const expense = [16, 20, 18, 24, 21, 21];
const months = ['Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const Legend = ({color, label}: {color: string; label: string}) => (
  <div style={{display: 'flex', alignItems: 'center', gap: 7}}>
    <span style={{width: 10, height: 10, borderRadius: 3, background: color}} />
    <span style={{fontSize: 14, color: C.muted}}>{label}</span>
  </div>
);

const Stat = ({
  label,
  value,
  color,
  start,
}: {
  label: string;
  value: number;
  color: string;
  start: number;
}) => {
  const frame = useCurrentFrame();
  return (
    <div
      style={{
        flex: 1,
        border: `1px solid ${C.line}`,
        borderRadius: 12,
        padding: '16px 18px',
        ...rise(frame, start, 16, 20),
      }}
    >
      <div style={{fontSize: 15, color: C.muted}}>{label}</div>
      <div
        style={{
          fontSize: 26,
          fontWeight: 700,
          color,
          marginTop: 8,
          fontVariantNumeric: 'tabular-nums',
          letterSpacing: -1,
        }}
      >
        <CountUp value={value} start={start + 6} dur={30} />
      </div>
    </div>
  );
};

export const Report = () => {
  const frame = useCurrentFrame();

  return (
    <AbsoluteFill
      style={{
        backgroundColor: C.paper,
        fontFamily: FONT,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Subtitles scene="report" bottom={176} />
      <SceneHeading eyebrow="LAPORAN" title="Angka yang enak dibaca." start={0} />
      <div style={{...rise(frame, 6, 22, 50)}}>
        <AppChrome>
          <div style={{display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end'}}>
            <div>
              <div style={{fontSize: 44, fontWeight: 700, letterSpacing: -1.5, color: C.ink}}>
                Laporan Keuangan
              </div>
              <div style={{fontSize: 20, color: C.muted, marginTop: 6}}>
                Ringkasan yang enak dibaca
              </div>
            </div>
            <div
              style={{
                fontSize: 16,
                fontWeight: 600,
                color: C.ink,
                border: `1px solid ${C.line}`,
                borderRadius: 8,
                padding: '9px 14px',
              }}
            >
              6 bulan terakhir
            </div>
          </div>

          <div
            style={{
              marginTop: 26,
              border: `1px solid ${C.line}`,
              borderRadius: 14,
              padding: 22,
              ...rise(frame, 20, 18, 24),
            }}
          >
            <div style={{display: 'flex', justifyContent: 'space-between', alignItems: 'center'}}>
              <div style={{fontSize: 18, fontWeight: 700, color: C.ink}}>Pemasukan vs Pengeluaran</div>
              <div style={{display: 'flex', gap: 16}}>
                <Legend color={C.green} label="Pemasukan" />
                <Legend color={C.salmon} label="Pengeluaran" />
              </div>
            </div>
            <div
              style={{
                height: 280,
                display: 'flex',
                alignItems: 'flex-end',
                gap: 14,
                marginTop: 22,
                borderBottom: `1px solid ${C.line}`,
              }}
            >
              {income.map((v, i) => (
                <div
                  key={i}
                  style={{
                    flex: 1,
                    display: 'flex',
                    alignItems: 'flex-end',
                    justifyContent: 'center',
                    gap: 6,
                    height: '100%',
                  }}
                >
                  <div
                    style={{
                      width: '38%',
                      height: v * 4.8 * prog(frame, 40 + i * 6, 26),
                      background: C.green,
                      borderRadius: '6px 6px 0 0',
                    }}
                  />
                  <div
                    style={{
                      width: '38%',
                      height: expense[i] * 4.8 * prog(frame, 46 + i * 6, 26),
                      background: C.salmon,
                      borderRadius: '6px 6px 0 0',
                    }}
                  />
                </div>
              ))}
            </div>
            <div style={{display: 'flex', gap: 14, marginTop: 10}}>
              {months.map((m) => (
                <div key={m} style={{flex: 1, textAlign: 'center', fontSize: 14, color: C.faint}}>
                  {m}
                </div>
              ))}
            </div>
          </div>

          <div style={{display: 'flex', gap: 14, marginTop: 20}}>
            <Stat label="Total pemasukan" value={222000000} color={C.green} start={170} />
            <Stat label="Total pengeluaran" value={120000000} color={C.red} start={182} />
            <Stat label="Laba bersih" value={102000000} color={C.ink} start={194} />
          </div>

          <div style={{marginTop: 16, fontSize: 15, color: C.faint, textAlign: 'right'}}>
            {rupiah(102000000)} laba bersih dalam 6 bulan
          </div>
        </AppChrome>
      </div>
      <Caption text="Laporan siap dibaca, kapan saja." start={260} end={330} />
    </AbsoluteFill>
  );
};
