import { chimeDegree, type Mood, type MusicParams, SCALES } from './music';

const ROOT_HZ = 220; // La 3
const hz = (semitones: number) => ROOT_HZ * 2 ** (semitones / 12);
const WAVE: Record<Mood, OscillatorType> = {
  a: 'sine',
  b: 'sawtooth',
  c: 'triangle',
  neutral: 'sine',
  writing: 'sine',
  finale: 'triangle',
};
const ARP = [0, 2, 4, 2, 1, 3, 4, 3];

/**
 * Motor Web Audio: secuenciador con planeación anticipada (cada 25 ms agenda las notas de los
 * siguientes 120 ms en el reloj del audio, sin tirones aunque el hilo principal esté ocupado).
 * Bajo en cada pulso, arpegio en corcheas, platillo en semicorcheas con intensidad alta y un
 * acorde largo cuando se está escribiendo. Los votos suenan como campanitas.
 */
export class MusicEngine {
  private ctx: AudioContext | null = null;
  private master: GainNode | null = null;
  private filter: BiquadFilterNode | null = null;
  private noise: AudioBuffer | null = null;
  private timer: ReturnType<typeof setInterval> | undefined;
  private nextTime = 0;
  private step = 0;
  private params: MusicParams = { mood: 'neutral', bpm: 76, intensity: 0.25, urgent: false };
  private volume = 0.5;

  static available(): boolean {
    return typeof window !== 'undefined' && 'AudioContext' in window;
  }

  /** Debe llamarse desde un clic (los navegadores no dejan sonar sin gesto). */
  start(): void {
    if (!MusicEngine.available() || this.timer) return;
    this.ctx ??= new AudioContext();
    void this.ctx.resume();
    if (!this.master) {
      this.master = this.ctx.createGain();
      this.filter = this.ctx.createBiquadFilter();
      this.filter.type = 'lowpass';
      this.filter.connect(this.master);
      this.master.connect(this.ctx.destination);
      this.noise = this.makeNoise(this.ctx);
    }
    this.master.gain.setTargetAtTime(this.volume * 0.35, this.ctx.currentTime, 0.2);
    this.applyFilter();
    this.nextTime = this.ctx.currentTime + 0.05;
    this.timer = setInterval(() => this.schedule(), 25);
  }

  stop(): void {
    clearInterval(this.timer);
    this.timer = undefined;
    if (this.ctx && this.master) this.master.gain.setTargetAtTime(0, this.ctx.currentTime, 0.1);
  }

  get playing(): boolean {
    return this.timer !== undefined;
  }

  setParams(p: MusicParams): void {
    this.params = p;
    this.applyFilter();
  }

  setVolume(v: number): void {
    this.volume = Math.min(1, Math.max(0, v));
    if (this.ctx && this.master && this.playing) this.master.gain.setTargetAtTime(this.volume * 0.35, this.ctx.currentTime, 0.1);
  }

  /** Campanita de un voto: en el modo de la opción votada, más aguda con más dinero. */
  chime(mood: Mood, amountCents: number, votePriceCents: number): void {
    if (!this.ctx || !this.master || !this.playing) return;
    const t = this.ctx.currentTime + 0.01;
    const f = hz(chimeDegree(mood, amountCents, votePriceCents));
    this.tone(f, t, 1.2, 'sine', 0.5, this.master);
    this.tone(f * 2.01, t, 0.8, 'sine', 0.18, this.master);
  }

  /** Fanfarria al cerrar la votación: arpegio ascendente rápido. */
  fanfare(mood: Mood): void {
    if (!this.ctx || !this.master || !this.playing) return;
    const scale = SCALES[mood];
    const t = this.ctx.currentTime + 0.02;
    [0, 1, 2, 3, 4].forEach((i) => {
      const deg = (scale[i % scale.length] ?? 0) + 12 * Math.floor(i / scale.length) + 12;
      this.tone(hz(deg), t + i * 0.09, 0.6, 'triangle', 0.4, this.master as GainNode);
    });
  }

  private applyFilter(): void {
    if (!this.ctx || !this.filter) return;
    const cutoff = 500 + 3500 * this.params.intensity;
    this.filter.frequency.setTargetAtTime(cutoff, this.ctx.currentTime, 0.3);
  }

  private schedule(): void {
    const ctx = this.ctx;
    if (!ctx || !this.filter) return;
    while (this.nextTime < ctx.currentTime + 0.12) {
      this.playStep(this.step, this.nextTime);
      this.nextTime += 60 / this.params.bpm / 4; // semicorchea
      this.step = (this.step + 1) % 32;
    }
  }

  private playStep(step: number, t: number): void {
    const { mood, intensity, bpm } = this.params;
    const out = this.filter as BiquadFilterNode;
    const scale = SCALES[mood];
    const beat = 60 / bpm;

    if (mood === 'writing') {
      if (step % 16 === 0) for (const deg of scale) this.tone(hz(deg - 12), t, beat * 4, 'sine', 0.12, out);
      if (step % 8 === 4) this.tone(hz((scale[step % scale.length] ?? 0) + 12), t, beat, 'sine', 0.08, out);
      return;
    }
    if (step % 4 === 0) this.tone(hz((step % 16 === 8 ? (scale[2] ?? 7) : 0) - 12), t, beat * 0.9, 'triangle', 0.35, out);
    if (step % 2 === 0) {
      const i = ARP[(step / 2) % ARP.length] ?? 0;
      const deg = (scale[i % scale.length] ?? 0) + (intensity > 0.6 && step % 8 === 6 ? 12 : 0);
      this.tone(hz(deg), t, beat * 0.45, WAVE[mood], 0.16 + 0.1 * intensity, out);
    }
    if (intensity > 0.55 && this.noise && this.ctx) this.hat(t, step % 4 === 2 ? 0.09 : 0.04);
  }

  private tone(freq: number, t: number, dur: number, type: OscillatorType, peak: number, out: AudioNode): void {
    const ctx = this.ctx;
    if (!ctx) return;
    const osc = ctx.createOscillator();
    const env = ctx.createGain();
    osc.type = type;
    osc.frequency.value = freq;
    env.gain.setValueAtTime(0.0001, t);
    env.gain.exponentialRampToValueAtTime(peak, t + 0.015);
    env.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    osc.connect(env).connect(out);
    osc.start(t);
    osc.stop(t + dur + 0.05);
  }

  private hat(t: number, peak: number): void {
    const ctx = this.ctx;
    if (!ctx || !this.noise || !this.master) return;
    const src = ctx.createBufferSource();
    const hp = ctx.createBiquadFilter();
    const env = ctx.createGain();
    src.buffer = this.noise;
    hp.type = 'highpass';
    hp.frequency.value = 7000;
    env.gain.setValueAtTime(peak, t);
    env.gain.exponentialRampToValueAtTime(0.0001, t + 0.05);
    src.connect(hp).connect(env).connect(this.master);
    src.start(t);
    src.stop(t + 0.06);
  }

  private makeNoise(ctx: AudioContext): AudioBuffer {
    const buffer = ctx.createBuffer(1, ctx.sampleRate * 0.5, ctx.sampleRate);
    const data = buffer.getChannelData(0);
    for (let i = 0; i < data.length; i++) data[i] = Math.random() * 2 - 1;
    return buffer;
  }
}
