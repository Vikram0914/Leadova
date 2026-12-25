import { Badge } from "@/components/ui/badge";
import { ScoreMeter } from "@/components/domain/score-meter";
import type { Opportunity } from "@/types/domain";
const labels = { website: "Website development", seo: "SEO", "business-profile": "Business profile", "google-ads": "Google Ads", "meta-ads": "Meta Ads" };
export function OpportunityCard({ opportunity }: { opportunity: Opportunity }) {
  return <div className="flex items-center justify-between gap-4 border-b py-4 last:border-0"><div><p className="font-medium">{labels[opportunity.service]}</p><p className="mt-1 text-xs text-muted-foreground">Reviewed {opportunity.analyzedAt} · {opportunity.confidence} confidence</p></div><div className="flex items-center gap-3"><Badge variant="secondary" className="capitalize">{opportunity.status}</Badge><ScoreMeter score={opportunity.score} /></div></div>;
}
