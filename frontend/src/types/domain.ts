export type Role = "admin" | "staff";
export type Service = "website" | "seo" | "business-profile" | "google-ads" | "meta-ads";
export type OpportunityStatus = "new" | "qualified" | "contacted" | "interested" | "negotiation" | "converted" | "lost";
export type Confidence = "high" | "medium" | "low";
export type FindingState = "observed" | "not-found-in-check" | "unable-to-verify";
export interface User { id: string; name: string; role: Role; initials: string }
export interface Source { id: string; provider: string; url?: string; retrievedAt: string }
export interface Evidence { id: string; summary: string; sourceId: string; observedAt: string; confidence: Confidence; state: FindingState }
export interface Finding { id: string; title: string; severity: Confidence; evidenceIds: string[]; recommendation: string }
export interface Audit { id: string; businessId: string; service: Service; createdAt: string; findingIds: string[] }
export type WebsiteCondition = "needs-review" | "listed" | "not-listed" | "unverified";
export interface Contact { id: string; businessId: string; channel: "phone" | "email" | "website-form"; value: string; verified: boolean }
export interface Business { id: string; name: string; industry: string; area: string; city: string; pin?: string; website?: string; websiteCondition: WebsiteCondition; ownerId?: string; sourceIds: string[]; updatedAt: string }
export interface Opportunity { id: string; businessId: string; service: Service; score: number; confidence: Confidence; status: OpportunityStatus; findingIds: string[]; ownerId?: string; analyzedAt: string }
export interface DiscoveryRun { id: string; query: string; status: "queued" | "running" | "partial" | "complete" | "failed" | "budget_blocked"; createdAt: string; resultCount: number }
export interface Activity { id: string; businessId: string; opportunityId?: string; userId: string; kind: "note" | "call" | "email" | "assignment" | "stage" | "follow-up" | "draft"; summary: string; createdAt: string }
export interface FollowUp { id: string; businessId: string; ownerId: string; dueAt: string; completedAt?: string; title: string; notes?: string }
export interface OutreachDraft { id: string; businessId: string; opportunityId: string; channel: "email" | "whatsapp"; language: "english" | "tamil"; body: string; approved: boolean; updatedAt: string }
export interface UsageRecord { id: string; providerId: "places" | "audit" | "ai"; period: string; requests: number; unitCost: number }
export interface BusinessDirectoryItem extends Business { opportunities: Opportunity[]; owner?: User; leadScore: number }
