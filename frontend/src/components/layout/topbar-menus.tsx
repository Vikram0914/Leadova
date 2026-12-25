"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { Bell, ChevronDown, LogOut, Search, Settings, Sparkles, PlugZap, ShieldCheck } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";
import { apiRequest } from "@/lib/api";
import { useAuth } from "@/lib/auth-context";

type Notification = { id: string; title: string; body: string | null; target_path: string | null; read_at: string | null; created_at: string };
type NotificationPage = { data: Notification[]; unread_count: number };

export function TopbarMenus({ prototype = false }: { prototype?: boolean }) {
  const router = useRouter();
  const auth = useAuth();
  const queryClient = useQueryClient();
  const role = auth.user?.role ?? "staff";
  const person = { person: auth.user?.name ?? "Team member", label: role === "admin" ? "Admin" : "Staff", initials: auth.user?.name.split(/\s+/).slice(0, 2).map((part) => part[0]?.toUpperCase()).join("") ?? "" };
  const notificationQuery = useQuery({ queryKey: ["notifications", auth.user?.id], enabled: !!auth.user, queryFn: ({ signal }) => apiRequest<NotificationPage>("/notifications?per_page=5", { signal }) });
  const notifications = notificationQuery.data;
  const notificationError = notificationQuery.error?.message ?? "";
  const loadNotifications = async () => { await notificationQuery.refetch(); };

  async function openNotification(item: Notification) {
    if (!item.read_at) {
      try { await apiRequest(`/notifications/${item.id}/read`, { method: "PATCH" }); await queryClient.invalidateQueries({ queryKey: ["notifications"] }); }
      catch (error) { toast.error(error instanceof Error ? error.message : "Could not mark notification as read."); }
    }
    if (item.target_path?.startsWith("/") && !item.target_path.startsWith("//")) router.push(item.target_path);
  }

  return <div className="flex items-center gap-2 sm:gap-3">
    <DropdownMenu onOpenChange={(open) => { if (open) void loadNotifications(); }}>
      <DropdownMenuTrigger render={<Button variant="ghost" size="icon" className={prototype ? "rounded-xl border border-[#e1e8e5]" : ""} aria-label={`Notifications, ${notifications?.unread_count ?? 0} unread`} />}><span className="relative"><Bell size={18} strokeWidth={1.5} />{!!notifications?.unread_count && <span aria-hidden className="absolute -right-0.5 -top-0.5 size-1.5 rounded-full bg-[#167d8d]" />}</span></DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-80 p-2"><DropdownMenuLabel className="px-2 py-2 text-sm font-medium text-[#18393e]">Notifications</DropdownMenuLabel><DropdownMenuSeparator />
        {notificationError ? <div className="px-2 py-4 text-sm text-red-700">{notificationError}<Button size="sm" variant="outline" className="mt-2" onClick={() => void loadNotifications()}>Retry</Button></div> : notifications ? notifications.data.length ? notifications.data.map((item) => <DropdownMenuItem key={item.id} className="flex-col items-start gap-1 px-2 py-2.5" onClick={() => void openNotification(item)}><span className={`text-sm text-[#18393e] ${item.read_at ? "" : "font-semibold"}`}>{item.title}</span>{item.body && <span className="text-xs text-muted-foreground">{item.body}</span>}</DropdownMenuItem>) : <div className="px-2 py-5 text-sm text-muted-foreground">No notifications yet</div> : <div className="px-2 py-5 text-sm text-muted-foreground">Loading notifications…</div>}
      </DropdownMenuContent>
    </DropdownMenu>
    <DropdownMenu>
      <DropdownMenuTrigger render={<Button variant="ghost" className="gap-2 px-1.5" aria-label="Profile menu" />}><span className={`flex size-9 items-center justify-center bg-[#e8eeee] text-xs font-medium text-[#1c3438] ${prototype ? "rounded-xl" : "rounded-full"}`}>{person.initials}</span><ChevronDown size={15} className={prototype ? "hidden" : "hidden text-muted-foreground sm:block"} /></DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-60 p-2"><DropdownMenuLabel className="px-2 py-2"><span className="block text-sm font-medium text-[#18393e]">{person.person}</span><span className="mt-1 block text-xs font-normal text-muted-foreground">{person.label} · {auth.user?.email}</span></DropdownMenuLabel><DropdownMenuSeparator />
        <DropdownMenuItem className="px-2 py-2" onClick={() => router.push("/discovery")}><Search size={16} /> Discover Leads</DropdownMenuItem>
        <DropdownMenuItem className="px-2 py-2" onClick={() => router.push("/opportunities")}><Sparkles size={16} /> Service Opportunities</DropdownMenuItem>
        <DropdownMenuItem className="px-2 py-2" onClick={() => router.push("/lead-review")}><ShieldCheck size={16} /> Lead Qualification</DropdownMenuItem>
        {role === "admin" && <DropdownMenuItem className="px-2 py-2" onClick={() => router.push("/integrations")}><PlugZap size={16} /> Integrations</DropdownMenuItem>}
        {role === "admin" && <DropdownMenuItem className="px-2 py-2" onClick={() => router.push("/settings")}><Settings size={16} /> Settings</DropdownMenuItem>}
        <DropdownMenuSeparator /><DropdownMenuItem className="px-2 py-2" onClick={() => void auth.logout().then(() => router.replace("/login")).catch((error) => toast.error(error instanceof Error ? error.message : "Could not sign out."))}><LogOut size={16} /> Sign out</DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  </div>;
}
