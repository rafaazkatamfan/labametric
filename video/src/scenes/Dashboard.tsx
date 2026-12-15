import {AbsoluteFill, useCurrentFrame} from 'remotion';
import {AppChrome} from '../components/AppChrome';
import {Subtitles} from '../components/Subtitles';
import {Caption, CountUp, SceneHeading, prog, rise, rupiah} from '../lib';
import {C, FONT} from '../theme';

const Legend = ({color, label}: {color: string; label: string}) => (
  <div style={{display: 'flex', alignItems: 'center', gap: 7}}>
    <span style={{width: 10, height: 10, borderRadius: 3, background: color}} />
    <span style={{fontSize: 14, color: C.muted}}>{label}</span>
  </div>
);

const Metric = ({
  label,
  target,
  start,
  accent,
  delta,
  deltaGood,
}: {
  label: string;
  target: number;
  start: number;
  accent: string;
  delta: string;
  deltaGood: boolean;
}) => {
  const frame = useCurrentFrame();
  return (
    <div
      style={{
        flex: 1,
        background: C.white,
        border: `1px solid ${C.line}`,
        borderRadius: 14,
        padding: '20px 20px 18px',
        borderTop: `4px solid ${accent}`,
        ...rise(frame, start, 16, 24),
      }}
    >
      <div
        style={{
          fontSize: 17,
          color: C.muted,
          letterSpacing: 1,
          fontWeight: 600,
          textTransform: 'uppercase',
        }}
      >
        {label}
      </div>
      <div
        style={{
          fontSize: 34,
          fontWeight: 700,
          color: C.ink,
          marginTop: 12,
          fontVariantNumeric: 'tabular-nums',
          letterSpacing: -1.4,
          whiteSpace: 'nowrap',
        }}
      >
        <CountUp value={target} start={start + 6} dur={34} />
      </div>
      <div style={{display: 'flex', alignItems: 'center', gap: 8, marginTop: 10}}>
        <span
          style={{
            fontSize: 14,
            fontWeight: 700,
            color: deltaGood ? C.green : C.red,
            background: deltaGood ? C.greenSoft : C.redSoft,
            padding: '3px 8px',
            borderRadius: 5,
          }}
        >
          {delta}
        </span>
        <span style={{fontSize: 14, color: C.faint}}>vs bulan lalu</span>
      </div>
    </div>
  );
};

const income = [26, 32, 29, 40, 36, 48];
const expense = [14, 18, 16, 22, 19, 21];
const months = ['Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const Cashflow = ({start}: {start: number}) => {
  const frame = useCurrentFrame();
  return (
    <div
      style={{
        flex: 1.4,
        border: `1px solid ${C.line}`,
        borderRadius: 14,
        padding: 20,
        ...rise(frame, start, 18, 26),
      }}
    >
      <div style={{fontSize: 18, fontWeight: 700, color: C.ink}}>Arus kas</div>
      <div style={{display: 'flex', gap: 16, marginTop: 8}}>
        <Legend color={C.green} label="Pemasukan" />
        <Legend color={C.salmon} label="Pengeluaran" />
      </div>
      <div
        style={{
          height: 200,
          display: 'flex',
          alignItems: 'flex-end',
          gap: 12,
          marginTop: 14,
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
              gap: 4,
              height: '100%',
            }}
          >
            <div
              style={{
                width: '38%',
                height: v * 3.4 * prog(frame, start + 12 + i * 4, 24),
                background: C.green,
                borderRadius: '5px 5px 0 0',
              }}
            />
            <div
              style={{
                width: '38%',
                height: expense[i] * 3.4 * prog(frame, start + 16 + i * 4, 24),
                background: C.salmon,
                borderRadius: '5px 5px 0 0',
              }}
            />
          </div>
        ))}
      </div>
      <div style={{display: 'flex', gap: 12, marginTop: 8}}>
        {months.map((m) => (
          <div key={m} style={{flex: 1, textAlign: 'center', fontSize: 13, color: C.faint}}>
            {m}
          </div>
        ))}
      </div>
    </div>
  );
};

const cats: Array<[string, number]> = [
  ['Bahan baku', 72],
  ['Sewa tempat', 54],
  ['Listrik & air', 38],
  ['Gaji karyawan', 30],
];

const Categories = ({start}: {start: number}) => {
  const frame = useCurrentFrame();
  return (
    <div
      style={{
        flex: 1,
        border: `1px solid ${C.line}`,
        borderRadius: 14,
        padding: 20,
        ...rise(frame, start, 18, 26),
      }}
    >
      <div style={{fontSize: 18, fontWeight: 700, color: C.ink}}>Pengeluaran</div>
      <div style={{fontSize: 14, color: C.muted, marginTop: 4}}>Per kategori</div>
      <div style={{display: 'flex', flexDirection: 'column', gap: 18, marginTop: 22}}>
        {cats.map(([name, pct], i) => (
          <div key={name} style={{...rise(frame, start + 18 + i * 8, 14, 14)}}>
            <div style={{display: 'flex', justifyContent: 'space-between', fontSize: 14, marginBottom: 7}}>
              <span style={{color: C.body}}>{name}</span>
              <span style={{color: C.muted, fontVariantNumeric: 'tabular-nums'}}>{pct}%</span>
            </div>
            <div style={{height: 7, background: C.primaryLight, borderRadius: 4, overflow: 'hidden'}}>
              <div
                style={{
                  height: '100%',
                  width: `${pct * prog(frame, start + 22 + i * 8, 24)}%`,
                  background: C.ink,
                  borderRadius: 4,
                }}
              />
            </div>
          </div>
        ))}
      </div>
    </div>
  );
};

export const Dashboard = () => {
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
      <Subtitles scene="dashboard" bottom={176} />
      <SceneHeading eyebrow="DASHBOARD" title="Satu layar, semua angka usaha kamu." start={0} />
      <div style={{...rise(frame, 6, 22, 50)}}>
        <AppChrome>
          <div style={{display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end'}}>
            <div>
              <div style={{fontSize: 44, fontWeight: 700, letterSpacing: -1.5, color: C.ink}}>
                Dashboard
              </div>
              <div style={{fontSize: 20, color: C.muted, marginTop: 6}}>
                Ringkasan keuangan toko kamu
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
                background: C.white,
              }}
            >
              Desember 2026
            </div>
          </div>

          <div style={{display: 'flex', gap: 16, marginTop: 28}}>
            <Metric label="Pemasukan" target={48750000} start={20} accent={C.green} delta="+12,4%" deltaGood />
            <Metric label="Pengeluaran" target={21300000} start={32} accent={C.red} delta="-3,1%" deltaGood />
            <Metric label="Laba bersih" target={27450000} start={44} accent={C.ink} delta="+18,7%" deltaGood />
          </div>

          <div style={{display: 'flex', gap: 16, marginTop: 20}}>
            <Cashflow start={70} />
            <Categories start={82} />
          </div>

          <div
            style={{
              marginTop: 18,
              fontSize: 15,
              color: C.faint,
              fontVariantNumeric: 'tabular-nums',
              textAlign: 'right',
            }}
          >
            {rupiah(48750000)} pemasukan · {rupiah(21300000)} pengeluaran bulan ini
          </div>
        </AppChrome>
      </div>
      <Caption text="Semua angka, langsung terlihat." start={250} end={360} />
    </AbsoluteFill>
  );
};
