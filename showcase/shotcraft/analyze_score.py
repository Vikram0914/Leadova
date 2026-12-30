"""Measure the new score's transient grid without changing its audio."""

from __future__ import annotations

import json
from pathlib import Path

import numpy as np
from scipy import signal
from scipy.io import wavfile

ROOT = Path(__file__).parent
SOURCE = ROOT / "audio-source" / "music-60s-59bd827ca502.wav"
RATE, raw = wavfile.read(SOURCE)
y = raw.astype(np.float64).mean(axis=1) / 32768.0
y = signal.resample_poly(y, 1, 4)
rate = RATE // 4
step = rate // 100


def envelope(low: float, high: float) -> np.ndarray:
    filt = signal.butter(4, [low, high], btype="bandpass", fs=rate, output="sos")
    band = signal.sosfilt(filt, y)
    power = band[: len(band) // step * step].reshape(-1, step)
    rms = np.sqrt((power * power).mean(axis=1))
    return signal.savgol_filter(rms, 5, 2)


kick = envelope(40, 160)
snare = envelope(170, 2500)
times = np.arange(len(kick)) / 100.0

def detect(env: np.ndarray, distance: int) -> list[dict[str, float]]:
    peaks, props = signal.find_peaks(
        env, distance=distance, prominence=np.percentile(env, 70) * 0.16
    )
    order = np.argsort(props["prominences"])[::-1]
    return [
        {"t": round(float(times[peaks[i]]), 3), "strength": round(float(props["prominences"][i]), 6)}
        for i in order
    ]


kick_hits = detect(kick, 26)
snare_hits = detect(snare, 20)

# Test a range of musical tempi. Scores are normalized per beat and favor a
# consistent kick-envelope local maximum over isolated peaks.
candidates = []
for bpm in np.arange(86, 151, 0.25):
    period = 60.0 / bpm
    for phase in np.arange(0, period, 0.01):
        grid = phase + np.arange(1, 120) * period
        grid = grid[(grid >= 5) & (grid <= 55)]
        idx = np.rint(grid * 100).astype(int)
        local = np.array([kick[max(0, i - 2) : i + 3].max() for i in idx])
        score = float(np.median(local) + 0.3 * np.mean(local))
        candidates.append((score, float(bpm), float(phase)))

candidates.sort(reverse=True)
best = candidates[0]
out = {
    "source": str(SOURCE.relative_to(ROOT)),
    "duration_seconds": round(len(raw) / RATE, 3),
    "sample_rate": RATE,
    "best_grid": {"bpm": round(best[1], 3), "period": round(60 / best[1], 6), "phase": round(best[2], 3), "score": round(best[0], 6)},
    "grid_candidates": [
        {"bpm": round(bpm, 3), "phase": round(phase, 3), "score": round(score, 6)}
        for score, bpm, phase in candidates[:10]
    ],
    "kick_hits": kick_hits[:100],
    "snare_hits": snare_hits[:100],
    "energy_by_second": [round(float(v), 5) for v in np.array_split(np.abs(y), 60) for v in [np.sqrt(np.mean(v * v))]],
}
(ROOT / "analysis").mkdir(exist_ok=True)
(ROOT / "analysis" / "beat_data.json").write_text(json.dumps(out, indent=2), encoding="utf-8")
print(json.dumps({k: out[k] for k in ["best_grid", "grid_candidates", "energy_by_second"]}, indent=2))
