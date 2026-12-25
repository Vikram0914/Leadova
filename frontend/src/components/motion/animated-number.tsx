"use client";

import { useEffect, useRef, useState } from "react";
import { useReducedMotion } from "@/hooks/use-reduced-motion";

export function AnimatedNumber({ value, digits = 0, suffix = "" }: { value: number; digits?: number; suffix?: string }) {
  const target = Number.isFinite(value) ? value : 0;
  const [displayed, setDisplayed] = useState(target);
  const previous = useRef(0);
  const span = useRef<HTMLSpanElement>(null);
  const reducedMotion = useReducedMotion();

  useEffect(() => {
    if (reducedMotion || !window.IntersectionObserver) return;
    let frame = 0;
    let started = false;
    const from = previous.current;
    const run = () => {
      if (started) return;
      started = true;
      const begin = performance.now();
      const tick = (time: number) => {
        const progress = Math.min(1, (time - begin) / 750);
        const eased = 1 - Math.pow(1 - progress, 3);
        setDisplayed(from + (target - from) * eased);
        if (progress < 1) frame = requestAnimationFrame(tick);
        else previous.current = target;
      };
      frame = requestAnimationFrame(tick);
    };
    const observer = new IntersectionObserver((entries) => {
      if (entries.some((entry) => entry.isIntersecting)) { observer.disconnect(); run(); }
    }, { threshold: 0.1 });
    if (span.current) observer.observe(span.current);
    return () => { observer.disconnect(); cancelAnimationFrame(frame); };
  }, [target, reducedMotion]);

  const rendered = reducedMotion ? target : displayed;
  return <span ref={span} aria-label={`${target.toLocaleString(undefined, { maximumFractionDigits: digits })}${suffix}`} className="tabular-nums"><span aria-hidden="true">{rendered.toLocaleString(undefined, { minimumFractionDigits: digits, maximumFractionDigits: digits })}{suffix}</span></span>;
}
