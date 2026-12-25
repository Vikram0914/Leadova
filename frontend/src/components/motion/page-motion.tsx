"use client";

import { useScrollReveal } from "@/hooks/use-scroll-reveal";

export function PageMotion({ children }: { children: React.ReactNode }) {
  const root = useScrollReveal();
  return <div ref={root} className="page-motion">{children}</div>;
}
