import {AbsoluteFill, Audio, Sequence, Series, staticFile} from 'remotion';
import {Dashboard} from './scenes/Dashboard';
import {Intro} from './scenes/Intro';
import {Outro} from './scenes/Outro';
import {Problem} from './scenes/Problem';
import {Report} from './scenes/Report';
import {Transactions} from './scenes/Transactions';
import {AUDIO_START, SceneKey} from './subtitles';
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
const Narration = ({scene}: {scene: SceneKey}) => (
  <Sequence from={AUDIO_START[scene]} durationInFrames={SCENES[scene] - AUDIO_START[scene]}>
    <Audio src={staticFile(`audio/${scene}.mp3`)} />
  </Sequence>
);

export const LabametricVideo = () => (
  <AbsoluteFill style={{backgroundColor: C.ink}}>
    <Series>
      <Series.Sequence durationInFrames={SCENES.intro}>
        <Intro />
        <Narration scene="intro" />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.problem}>
        <Problem />
        <Narration scene="problem" />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.dashboard}>
        <Dashboard />
        <Narration scene="dashboard" />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.transactions}>
        <Transactions />
        <Narration scene="transactions" />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.report}>
        <Report />
        <Narration scene="report" />
      </Series.Sequence>
      <Series.Sequence durationInFrames={SCENES.outro}>
        <Outro />
        <Narration scene="outro" />
      </Series.Sequence>
    </Series>
  </AbsoluteFill>
);
