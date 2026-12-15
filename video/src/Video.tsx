import {AbsoluteFill, Audio, Sequence, Series, staticFile} from 'remotion';
import {Dashboard} from './scenes/Dashboard';
import {Intro} from './scenes/Intro';
import {Outro} from './scenes/Outro';
import {Problem} from './scenes/Problem';
import {Report} from './scenes/Report';
import {Transactions} from './scenes/Transactions';
import {C} from './theme';

// Durasi tiap adegan dalam frame (30 fps). Total = 1710 frame = 57 detik.
// Adegan problem dan outro diperpanjang agar voice-over tidak terpotong.
export const SCENES = {
  intro: 150,
  problem: 240,
  dashboard: 360,
  transactions: 330,
  report: 330,
  outro: 300,
} as const;

export const DURATION =
  SCENES.intro + SCENES.problem + SCENES.dashboard + SCENES.transactions + SCENES.report + SCENES.outro;

/** Voice-over per adegan (file hasil scripts/generate_voice.py). */
const Narration = ({file, start, dur}: {file: string; start: number; dur: number}) => (
  <Sequence from={start} durationInFrames={dur}>
    <Audio src={staticFile(`audio/${file}.mp3`)} />
  </Sequence>
);

export const LabametricVideo = () => (
  <AbsoluteFill style={{backgroundColor: C.ink}}>
    <Series>
      <Series.Sequence durationInFrames={SCENES.intro}>
        <Intro />
        <Narration file="intro" start={0} dur={SCENES.intro} />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.problem}>
        <Problem />
        <Narration file="problem" start={4} dur={SCENES.problem - 4} />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.dashboard}>
        <Dashboard />
        <Narration file="dashboard" start={4} dur={SCENES.dashboard - 4} />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.transactions}>
        <Transactions />
        <Narration file="transactions" start={4} dur={SCENES.transactions - 4} />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.report}>
        <Report />
        <Narration file="report" start={4} dur={SCENES.report - 4} />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.outro}>
        <Outro />
        <Narration file="outro" start={4} dur={SCENES.outro - 4} />
      </Series.Sequence>
    </Series>
  </AbsoluteFill>
);
