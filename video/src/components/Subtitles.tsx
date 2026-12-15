import {AbsoluteFill, interpolate, useCurrentFrame} from 'remotion';
import {CLAMP} from '../lib';
import {SceneKey, SUBTITLES} from '../subtitles';
import {C, FONT} from '../theme';

/** Subtitle mengikuti timing kalimat dari voice-over (lihat src/subtitles.ts). */
export const Subtitles = ({
  scene,
  bottom = 170,
  onDark = false,
}: {
  scene: SceneKey;
  bottom?: number;
  onDark?: boolean;
}) => {
  const frame = useCurrentFrame();
  const segment = SUBTITLES[scene].find((s) => frame >= s.start && frame < s.end);
  if (!segment) return null;

  const opacity = interpolate(
    frame,
    [segment.start, segment.start + 4, segment.end - 4, segment.end],
    [0, 1, 1, 0],
    CLAMP,
  );

  return (
    <AbsoluteFill
      style={{
        pointerEvents: 'none',
        justifyContent: 'flex-end',
        alignItems: 'center',
        paddingBottom: bottom,
      }}
    >
      <div
        style={{
          fontFamily: FONT,
          fontSize: 30,
          fontWeight: 600,
          lineHeight: 1.35,
          color: C.white,
          background: onDark ? 'rgba(255, 255, 255, 0.12)' : 'rgba(16, 16, 16, 0.86)',
          borderRadius: 10,
          padding: '12px 22px',
          maxWidth: 900,
          textAlign: 'center',
          opacity,
        }}
      >
        {segment.text}
      </div>
    </AbsoluteFill>
  );
};
