import type { Evidence, Source } from "@/types/domain";
export function EvidenceItem({ evidence, source }: { evidence: Evidence; source?: Source }) {
  return <div className="border-l-2 border-[#167d8d] pl-4"><p className="text-sm leading-6">{evidence.summary}</p><p className="mt-1 text-xs text-muted-foreground">{source?.provider ?? "Unknown source"} · {evidence.observedAt} · {evidence.confidence} confidence</p></div>;
}
