import type { Role } from "@/types/domain";

export type NavItem = { href: string; label: string; description: string; roles: Role[] };
export type NavGroup = { label: string; items: NavItem[] };
const all: Role[] = ["admin", "staff"];
const leadership: Role[] = ["admin"];
const admin: Role[] = ["admin"];
export const navigation: NavGroup[] = [
  { label: "Workspace", items: [{ href: "/dashboard", label: "Overview", description: "Daily discovery, opportunities, pipeline, and follow-ups.", roles: all }] },
  { label: "Lead Intelligence", items: [
    { href: "/discovery", label: "Discover Leads", description: "Search for businesses using location and service criteria.", roles: all },
    { href: "/discovery/history", label: "Discovery History", description: "Review searches, run statuses, and results.", roles: all },
    { href: "/lead-review", label: "Lead Qualification", description: "Verify contact paths, review evidence, and measure the source funnel.", roles: all },
    { href: "/businesses", label: "Businesses", description: "One master record for each business and its opportunities.", roles: all },
    { href: "/opportunities", label: "Opportunities", description: "Service-specific opportunities with scores and evidence.", roles: all },
    { href: "/reports", label: "Intelligence Reports", description: "Evidence-backed website, SEO, ads, and profile findings.", roles: all },
  ] },
  { label: "Sales Management", items: [
    { href: "/crm", label: "CRM Pipeline", description: "Track prospects from new through converted or lost.", roles: all },
    { href: "/follow-ups", label: "Follow-ups", description: "Today, upcoming, overdue, and completed actions.", roles: all },
    { href: "/outreach", label: "Outreach Assistant", description: "Prepare editable drafts for human review.", roles: all },
    { href: "/activity", label: "Activity History", description: "Calls, notes, assignments, and other team activity.", roles: all },
  ] },
  { label: "Automation", items: [
    { href: "/automation", label: "Automation Rules", description: "Configure and review recurring workflows.", roles: leadership },
    { href: "/automation/schedules", label: "Scheduled Searches", description: "Set search frequency, limits, and run windows.", roles: leadership },
    { href: "/integrations", label: "Integrations", description: "Review approved provider connection states.", roles: admin },
  ] },
  { label: "Administration", items: [
    { href: "/ownership", label: "Workspace Policy", description: "Budget, security, and retention controls.", roles: admin },
    { href: "/usage", label: "API Usage & Costs", description: "Track requests, estimated spend, and budgets.", roles: leadership },
    { href: "/team", label: "Team Management", description: "Review users, roles, and assignments.", roles: admin },
    { href: "/settings", label: "Settings", description: "Workspace, notification, security, and retention preferences.", roles: admin },
    { href: "/audit-logs", label: "Audit Logs", description: "Review administrative and record change history.", roles: admin },
  ] },
];
export const flatNavigation = navigation.flatMap((group) => group.items.map((item) => ({ ...item, group: group.label })));
export function findRoute(pathname: string) {
  const direct = flatNavigation.find((item) => item.href === pathname);
  if (direct) return direct;
  const [section, id, action] = pathname.slice(1).split("/");
  if (!id || (action && !(section === "team" && action === "edit")) || pathname.slice(1).split("/").length > 3) return undefined;
  const parent = flatNavigation.find((item) => item.href === `/${section}`);
  if (!parent || !["businesses", "opportunities", "reports", "follow-ups", "team"].includes(section)) return undefined;
  if (section === "follow-ups") return { ...parent, href: pathname, label: "Follow-up details" };
  if (section === "team") return { ...parent, href: pathname, label: action === "edit" ? "Edit staff" : "Staff details" };
  const label = section === "businesses" ? "Business details" : section === "opportunities" ? "Opportunity details" : "Report details";
  return { ...parent, href: pathname, label };
}
