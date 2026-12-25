"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { ChevronLeft, ChevronRight, CircleHelp, Menu, Search } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { TopbarMenus } from "@/components/layout/topbar-menus";
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { findRoute, navigation } from "@/lib/navigation";
import { navIcons } from "@/lib/nav-icons";
import { useAuth } from "@/lib/auth-context";
import { useQuery } from "@tanstack/react-query";
import { apiRequest } from "@/lib/api";
import { PageMotion } from "@/components/motion/page-motion";

export function AppShell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const auth = useAuth();
  const role = auth.user?.role ?? "staff";
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [search, setSearch] = useState("");
  const searchRef = useRef<HTMLInputElement>(null);
  useEffect(() => { const shortcut = (event: KeyboardEvent) => { if (event.key === "/" && !["INPUT", "TEXTAREA"].includes((document.activeElement as HTMLElement)?.tagName)) { event.preventDefault(); searchRef.current?.focus(); } }; document.addEventListener("keydown", shortcut); return () => document.removeEventListener("keydown", shortcut); }, []);
  useEffect(() => { if (!auth.user && !auth.loading && !auth.error) router.replace("/login"); }, [auth.user, auth.loading, auth.error, router]);
  const person = auth.user ? { initials: auth.user.name.split(/\s+/).slice(0, 2).map((part) => part[0]?.toUpperCase()).join(""), label: auth.user.role, person: auth.user.name } : { initials: "", label: "staff", person: "" };
  const route = findRoute(pathname);
  const parts = pathname.split("/").filter(Boolean);
  const detailPath = parts.length >= 2 && ["businesses", "opportunities", "reports", "follow-ups", "team"].includes(parts[0]) ? `${parts[0] === "team" ? "/users" : `/${parts[0]}`}/${parts[1]}` : null;
  const detail = useQuery({ queryKey: ["breadcrumb", detailPath], enabled: !!auth.user && !!detailPath && !!route?.roles.includes(role), queryFn: ({ signal }) => apiRequest<{ data: { name?: string; title?: string; business_name?: string } }>(detailPath!, { signal }).then((r) => r.data) });
  const routeTitle = detail.data?.name ?? detail.data?.title ?? detail.data?.business_name ?? route?.label ?? "Leadova";

  if (auth.loading) return <div className="grid min-h-screen place-items-center text-sm text-[#526a6c]">Checking your session…</div>;
  if (auth.error) return <div className="grid min-h-screen place-items-center p-6"><div className="max-w-sm rounded-xl border bg-white p-6"><h1 className="text-lg font-semibold">Could not connect to Leadova</h1><p className="mt-2 text-sm text-muted-foreground">{auth.error}</p><Button className="mt-4" onClick={() => void auth.refresh()}>Try again</Button></div></div>;
  if (!auth.user) return null;

  const sidebar = (mobile: boolean) => <div className="flex h-full flex-col bg-[#0f3234] text-[#cfe3dd]">
    <Link href="/dashboard" onClick={() => setMobileOpen(false)} className={`flex min-h-16 items-center gap-3 px-5 ${collapsed && !mobile ? "justify-center" : ""}`} aria-label="Leadova overview"><img src="/leadova-mark.png" alt="" width={32} height={32} className="leadova-brand-mark" />{(!collapsed || mobile) && <span className="font-heading text-[19px] font-semibold tracking-[-0.02em]">Leadova</span>}</Link>
    <nav className="sidebar-scroll min-h-0 flex-1 overflow-y-auto px-3" aria-label="Primary navigation">
      {navigation.map((group) => { const items = group.items.filter((item) => item.roles.includes(role) && !["/lead-review", "/integrations", "/ownership"].includes(item.href)); if (!items.length) return null; return <div className="mt-[14px]" key={group.label}><p className={`px-[10px] pb-[6px] text-xs font-medium text-[#8db0a7] ${collapsed && !mobile ? "sr-only" : ""}`}>{group.label}</p><div>{items.map((item) => { const active = pathname === item.href || (["/businesses", "/opportunities", "/reports"].includes(item.href) && pathname.startsWith(`${item.href}/`)); const Icon = navIcons[item.href]; const icon = <Icon size={18} strokeWidth={1.8} aria-hidden />; const link = <Link key={item.href} href={item.href} onClick={() => setMobileOpen(false)} aria-current={active ? "page" : undefined} className={`prototype-nav-link ${active ? "is-active" : ""} ${collapsed && !mobile ? "justify-center" : ""}`}><span className="flex size-[18px] shrink-0 items-center justify-center">{icon}</span>{(!collapsed || mobile) && <span className="truncate">{item.label}</span>}</Link>; return collapsed && !mobile ? <Tooltip key={item.href}><TooltipTrigger render={link} /><TooltipContent side="right">{item.label}</TooltipContent></Tooltip> : link; })}</div></div>; })}
    </nav>
    <div className="mt-auto p-3"><div className={`flex items-center gap-2 ${collapsed && !mobile ? "justify-center" : ""}`}><Dialog><DialogTrigger render={<button className="flex size-9 items-center justify-center rounded-xl text-[#cfe3dd] hover:bg-white/10" aria-label="Help and workflow guide" />}><CircleHelp size={17} strokeWidth={1.5} /></DialogTrigger><DialogContent><DialogHeader><DialogTitle>Using Leadova</DialogTitle><DialogDescription>Manage real businesses and opportunities in your workspace.</DialogDescription></DialogHeader><div className="space-y-3 text-sm leading-6"><p>Start with Discover Leads, review evidence on an opportunity, then move it through CRM and schedule a follow-up.</p><p>Automation and integrations require configuration. Outreach drafts are for human review; sending is not enabled.</p><p>Use the profile menu for quick links to discovery and opportunities.</p></div></DialogContent></Dialog>{!mobile && <button onClick={() => setCollapsed((value) => !value)} aria-label={collapsed ? "Expand sidebar" : "Collapse sidebar"} className="flex size-9 items-center justify-center rounded-xl text-[#cfe3dd] hover:bg-white/10">{collapsed ? <ChevronRight size={17} /> : <ChevronLeft size={17} />}</button>}</div><div className={`mt-2 flex items-center gap-[10px] rounded-[14px] bg-white/[.07] p-[10px] ${collapsed && !mobile ? "justify-center" : ""}`}><span className="flex size-[34px] shrink-0 items-center justify-center rounded-[10px] bg-[#c3ebdc] text-xs font-semibold text-[#0f3234]">{person.initials}</span>{(!collapsed || mobile) && <span className="min-w-0"><b className="block truncate text-[13.5px] font-semibold text-white">Leadova workspace</b><span className="block text-xs text-[#8db0a7]">Team access</span></span>}</div></div>
  </div>;

  return <div className="min-h-screen lg:flex"><aside className={`hidden shrink-0 lg:sticky lg:top-0 lg:block lg:h-screen ${collapsed ? "lg:w-[72px]" : "lg:w-[268px]"}`}>{sidebar(false)}</aside><Sheet open={mobileOpen} onOpenChange={setMobileOpen}><SheetContent side="left" className="w-72 border-0 p-0"><SheetTitle className="sr-only">Navigation</SheetTitle>{sidebar(true)}</SheetContent></Sheet><div className="min-w-0 flex-1"><header className="app-topbar sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-[#e1e8e5] bg-white px-4 lg:px-7"><div className="flex min-w-0 items-center gap-3"><Button variant="ghost" size="icon" className="mobile-nav-trigger lg:hidden" aria-label="Open navigation" onClick={() => setMobileOpen(true)}><Menu size={20} /></Button><span className="hidden text-sm text-muted-foreground sm:inline">{route?.group ?? "Workspace"}</span><span className="hidden text-muted-foreground sm:inline">/</span><span className="hidden truncate text-sm font-medium sm:inline">{routeTitle}</span></div><div className="flex min-w-0 items-center gap-2"><form className="flex h-10 min-w-0 items-center gap-2 rounded-xl border border-[#e1e8e5] bg-[#f5f8f7] px-3 focus-within:border-[#23696c] focus-within:bg-white focus-within:ring-2 focus-within:ring-[#23696c]/15 sm:w-[260px]" onSubmit={(event) => { event.preventDefault(); router.push(`/businesses?q=${encodeURIComponent(search.trim())}`); }}><Search size={16} className="shrink-0 text-[#5f7273]" /><input ref={searchRef} value={search} onChange={(event) => setSearch(event.target.value)} type="search" placeholder={pathname === "/automation/schedules" ? "Search schedules" : "Search anything"} aria-label="Search businesses" className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-[#5f7273]" /><kbd className="hidden rounded-md border border-[#e1e8e5] px-1.5 text-xs text-[#5f7273] sm:inline">/</kbd></form><TopbarMenus prototype /></div></header><main id="main-content" className="mx-auto max-w-[1240px] px-5 py-5"><div className="sr-only"><Link href="/dashboard" className="hover:text-foreground">Workspace</Link><span>/</span>{route && route.group !== "Workspace" && <><span>{route.group}</span><span>/</span></>}<span className="font-medium text-foreground">{routeTitle}</span></div>{route && !route.roles.includes(role) ? <div className="rounded-xl border bg-white p-8"><h1 className="text-2xl font-medium">This page requires admin access</h1><p className="mt-2 text-muted-foreground">Your account cannot open this page.</p><Button className="mt-5" onClick={() => router.push("/dashboard")}>Go to overview</Button></div> : <PageMotion key={pathname}>{children}</PageMotion>}</main><footer className="mx-auto max-w-[1240px] px-5 pb-5 text-xs text-[#5f7273]"><span>Geoapify place data: </span><a className="underline underline-offset-2 hover:text-[#0f3234]" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">© OpenStreetMap contributors</a><span> · </span><a className="underline underline-offset-2 hover:text-[#0f3234]" href="https://www.geoapify.com/" target="_blank" rel="noreferrer">Geoapify</a></footer></div></div>;
}







