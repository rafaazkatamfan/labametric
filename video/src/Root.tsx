import {Composition} from 'remotion';
import {DURATION, LabametricVideo} from './Video';
import {FPS, HEIGHT, WIDTH} from './theme';

export const RemotionRoot = () => (
  <Composition
    id="LabametricReels"
    component={LabametricVideo}
    durationInFrames={DURATION}
    fps={FPS}
    width={WIDTH}
    height={HEIGHT}
  />
);
