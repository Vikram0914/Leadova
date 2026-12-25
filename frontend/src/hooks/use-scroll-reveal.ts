"use client";

import { useEffect, useRef } from "react";
import { useReducedMotion } from "@/hooks/use-reduced-motion";

const targets = "[data-motion], .motion-surface, .reports-card, .ov-row, header, section, article";

export function useScrollReveal() {
  const rootRef = useRef<HTMLDivElement>(null);
  const reducedMotion = useReducedMotion();

  useEffect(() => {
    const root = rootRef.current;
    if (!root || reducedMotion || !window.IntersectionObserver) return;
    const observer = new IntersectionObserver((entries) => {
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        const element = entry.target as HTMLElement;
        element.removeAttribute("data-reveal-pending");
        element.setAttribute("data-reveal-visible", "true");
        observer.unobserve(element);
      }
    }, { threshold: 0.06, rootMargin: "0px 0px -20px 0px" });
    const scan = () => {
      for (const element of root.querySelectorAll<HTMLElement>(targets)) {
        if (element.dataset.motionSeen || element.closest("[role='dialog']")) continue;
        element.dataset.motionSeen = "true";
        element.dataset.scrollReveal = "true";
        if (element.getBoundingClientRect().top < window.innerHeight - 16) {
          element.dataset.revealImmediate = "true";
          element.dataset.revealVisible = "true";
        } else {
          element.dataset.revealPending = "true";
          observer.observe(element);
        }
      }
    };
    scan();
    const mutations = new MutationObserver(scan);
    mutations.observe(root, { childList: true, subtree: true });
    return () => {
      mutations.disconnect();
      observer.disconnect();
      root.querySelectorAll<HTMLElement>("[data-reveal-pending]").forEach((element) => element.removeAttribute("data-reveal-pending"));
    };
  }, [reducedMotion]);

  return rootRef;
}
