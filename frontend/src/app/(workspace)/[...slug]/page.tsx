import { notFound, redirect } from "next/navigation";
import { LiveDashboard } from "@/components/live/dashboard";
import { LiveBusinesses } from "@/components/live/businesses";
import { LiveDiscovery, LiveDiscoveryHistory } from "@/components/live/discovery";
import { ExactSchedulesPage } from "@/components/live/schedules-exact";
import { LiveOpportunityDetail, LiveReportsPage, LiveReportDetail } from "@/components/intelligence/live-pages";
import { ExactOpportunitiesPage } from "@/components/intelligence/opportunities-exact";
import { LiveBusinessProfile } from "@/components/live/business-detail";
import { LiveCrm, LiveFollowUpDetail, LiveActivity, LiveOutreach } from "@/components/live/sales";
import { ExactFollowUpsPage } from "@/components/live/followups-exact";
import { LiveAutomation, LiveIntegrations, LiveUsage, LiveAuditLogs } from "@/components/live/operations";
import { TeamManagementPage } from "@/components/admin/team-management-page";
import { StaffDetailPage } from "@/components/admin/staff-detail-page";
import { StaffEditPage } from "@/components/admin/staff-edit-page";
import { WorkspaceSettingsPage } from "@/components/admin/workspace-settings-page";
import { LiveLeadReview } from "@/components/live/lead-review";
import { flatNavigation, findRoute } from "@/lib/navigation";

export function generateStaticParams() { return flatNavigation.map((item) => ({ slug: item.href.slice(1).split("/") })); }
export default async function WorkspacePage({ params, searchParams }: { params: Promise<{ slug: string[] }>; searchParams: Promise<{ business?: string; run?: string; search_id?: string; q?: string; industry?: string; area?: string; opportunity?: string; status?: string; edit?: string }> }) {
  const { slug } = await params;
  const pathname = `/${slug.join("/")}`;
  const route = findRoute(pathname);
  if (!route) notFound();
  if (pathname === "/dashboard") return <LiveDashboard />;
  if (pathname === "/discovery") return <LiveDiscovery />;
  if (pathname === "/discovery/history") return <LiveDiscoveryHistory runId={(await searchParams).run} searchId={(await searchParams).search_id} />;
  if (pathname === "/lead-review") return <LiveLeadReview initialStatus={(await searchParams).status} />;
  if (pathname === "/automation/schedules") return <ExactSchedulesPage />;
  if (pathname === "/automation") return <LiveAutomation />;
  if (pathname === "/integrations") return <LiveIntegrations />;
  if (pathname === "/usage") return <LiveUsage />;
  if (pathname === "/ownership") return <WorkspaceSettingsPage policy />;
  if (pathname === "/team") return <TeamManagementPage />;
  if (slug[0] === "team" && slug.length === 2) return <StaffDetailPage id={slug[1]} />;
  if (slug[0] === "team" && slug.length === 3 && slug[2] === "edit") return <StaffEditPage id={slug[1]} />;
  if (pathname === "/settings") return <WorkspaceSettingsPage />;
  if (pathname === "/audit-logs") return <LiveAuditLogs />;
  if (pathname === "/businesses") { const id = (await searchParams).business; if (id) redirect(`/businesses/${id}`); return <LiveBusinesses initialQuery={(await searchParams).q} />; }
  if (slug[0] === "businesses" && slug.length === 2) return <LiveBusinessProfile id={slug[1]} initialEdit={(await searchParams).edit === "1"} />;
  if (pathname === "/opportunities") { const status = (await searchParams).status; return <ExactOpportunitiesPage key={status ?? "new"} initialStatus={status} />; }
  if (slug[0] === "opportunities" && slug.length === 2) return <LiveOpportunityDetail id={slug[1]} />;
  if (pathname === "/reports") return <LiveReportsPage />;
  if (slug[0] === "reports" && slug.length === 2) return <LiveReportDetail id={slug[1]} />;
  if (pathname === "/crm") return <LiveCrm />;
  if (pathname === "/follow-ups") return <ExactFollowUpsPage initialBusinessId={(await searchParams).business} />;
  if (slug[0] === "follow-ups" && slug.length === 2) return <LiveFollowUpDetail id={slug[1]} />;
  if (pathname === "/activity") return <LiveActivity />;
  if (pathname === "/outreach") return <LiveOutreach />;
  notFound();
}

