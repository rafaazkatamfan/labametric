import {AbsoluteFill, useCurrentFrame} from 'remotion';
import {AppChrome} from '../components/AppChrome';
import {Subtitles} from '../components/Subtitles';
import {Caption, SceneHeading, rise, rupiah} from '../lib';
import {C, FONT} from '../theme';

type Row = {
  date: string;
  title: string;
  cat: string;
  amount: number;
  income: boolean;
};

const rows: Row[] = [
  {date: '12 Des', title: 'Penjualan kafe', cat: 'Pemasukan', amount: 2450000, income: true},
  {date: '12 Des', title: 'Beli bahan baku', cat: 'Pengeluaran', amount: 780000, income: false},
  {date: '11 Des', title: 'Bayar listrik', cat: 'Pengeluaran', amount: 420000, income: false},
  {date: '10 Des', title: 'Penjualan online', cat: 'Pemasukan', amount: 1820000, income: true},
  {date: '09 Des', title: 'Sewa tempat', cat: 'Pengeluaran', amount: 1500000, income: false},
];

const RowView = ({row, start, highlight = false}: {row: Row; start: number; highlight?: boolean}) => {
  const frame = useCurrentFrame();
  return (
    <div
      style={{
        display: 'grid',
        gridTemplateColumns: '110px 1fr 150px 180px',
        alignItems: 'center',
        padding: '15px 20px',
        background: highlight ? C.greenSoft : C.white,
        borderBottom: `1px solid ${C.line}`,
        ...rise(frame, start, 16, 20),
      }}
    >
      <span style={{fontSize: 15, color: C.muted}}>{row.date}</span>
      <span style={{fontSize: 16, fontWeight: 600, color: C.ink}}>{row.title}</span>
      <span>
        <span
          style={{
            fontSize: 13,
            fontWeight: 600,
            color: row.income ? C.green : C.red,
            background: row.income ? C.greenSoft : C.redSoft,
            padding: '4px 9px',
            borderRadius: 5,
          }}
        >
          {row.cat}
        </span>
      </span>
      <span
        style={{
          fontSize: 17,
          fontWeight: 700,
          textAlign: 'right',
          color: row.income ? C.green : C.red,
          fontVariantNumeric: 'tabular-nums',
        }}
      >
        {row.income ? '+' : '-'} {rupiah(row.amount)}
      </span>
    </div>
  );
};

export const Transactions = () => {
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
      <Subtitles scene="transactions" bottom={176} />
      <SceneHeading eyebrow="TRANSAKSI" title="Catat sekali, langsung rapi." start={0} />
      <div style={{...rise(frame, 6, 22, 50)}}>
        <AppChrome>
          <div style={{display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end'}}>
            <div>
              <div style={{fontSize: 44, fontWeight: 700, letterSpacing: -1.5, color: C.ink}}>
                Transaksi
              </div>
              <div style={{fontSize: 20, color: C.muted, marginTop: 6}}>
                Semua catatan, dalam satu tempat
              </div>
            </div>
            <div
              style={{
                background: C.ink,
                color: C.white,
                fontSize: 16,
                fontWeight: 600,
                borderRadius: 8,
                padding: '12px 18px',
              }}
            >
              + Catat Transaksi
            </div>
          </div>

          <div
            style={{
              marginTop: 28,
              border: `1px solid ${C.line}`,
              borderRadius: 14,
              overflow: 'hidden',
            }}
          >
            <div
              style={{
                display: 'grid',
                gridTemplateColumns: '110px 1fr 150px 180px',
                padding: '13px 20px',
                background: C.chrome,
                borderBottom: `1px solid ${C.line}`,
                fontSize: 13,
                fontWeight: 700,
                letterSpacing: 1,
                color: C.muted,
                textTransform: 'uppercase',
              }}
            >
              <span>Tanggal</span>
              <span>Keterangan</span>
              <span>Jenis</span>
              <span style={{textAlign: 'right'}}>Nominal</span>
            </div>
            {rows.map((row, i) => (
              <RowView key={row.title} row={row} start={26 + i * 14} />
            ))}
            <RowView
              row={{date: 'Hari ini', title: 'Penjualan baru', cat: 'Pemasukan', amount: 950000, income: true}}
              start={196}
              highlight
            />
          </div>

          <div style={{marginTop: 18, fontSize: 15, color: C.faint}}>
            6 transaksi tercatat · pemasukan dan pengeluaran terpisah rapi
          </div>
        </AppChrome>
      </div>
      <Caption text="Catat sekali, langsung masuk ke laporan." start={260} end={330} />
    </AbsoluteFill>
  );
};
