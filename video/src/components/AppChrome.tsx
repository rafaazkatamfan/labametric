import type {ReactNode} from 'react';
import {BrandMark} from '../lib';
import {C, FONT, SITE_URL} from '../theme';

/** Jendela browser + header aplikasi sebagai wadah mockup dashboard. */
export const AppChrome = ({children}: {children: ReactNode}) => (
  <div
    style={{
      width: 960,
      background: C.white,
      border: `1px solid ${C.line}`,
      borderRadius: 18,
      overflow: 'hidden',
      boxShadow: '0 30px 70px rgba(0, 0, 0, 0.10)',
      fontFamily: FONT,
    }}
  >
    {/* Bilah browser */}
    <div
      style={{
        height: 50,
        background: C.chrome,
        borderBottom: `1px solid ${C.line}`,
        display: 'flex',
        alignItems: 'center',
        padding: '0 20px',
        gap: 8,
      }}
    >
      <span style={{width: 11, height: 11, borderRadius: '50%', background: C.red}} />
      <span style={{width: 11, height: 11, borderRadius: '50%', background: '#E8B23A'}} />
      <span style={{width: 11, height: 11, borderRadius: '50%', background: C.green}} />
      <div
        style={{
          marginLeft: 18,
          flex: 1,
          height: 26,
          borderRadius: 6,
          background: C.white,
          border: `1px solid ${C.line}`,
          display: 'flex',
          alignItems: 'center',
          padding: '0 12px',
          fontSize: 14,
          color: C.muted,
        }}
      >
        {SITE_URL}
      </div>
    </div>

    {/* Header aplikasi */}
    <div
      style={{
        height: 66,
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'space-between',
        padding: '0 28px',
        borderBottom: `1px solid ${C.line}`,
      }}
    >
      <div style={{display: 'flex', alignItems: 'center', gap: 10}}>
        <BrandMark size={30} />
        <span style={{fontWeight: 700, fontSize: 19, letterSpacing: -0.6}}>LabaMetric</span>
      </div>
      <div style={{display: 'flex', alignItems: 'center', gap: 14}}>
        <span style={{fontSize: 14, color: C.muted}}>Rafatamvan</span>
        <span
          style={{
            width: 32,
            height: 32,
            borderRadius: '50%',
            background: C.primaryLight,
            color: C.ink,
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            fontWeight: 700,
            fontSize: 14,
          }}
        >
          R
        </span>
      </div>
    </div>

    <div style={{padding: 28}}>{children}</div>
  </div>
);
