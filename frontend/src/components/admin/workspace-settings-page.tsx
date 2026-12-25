"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { teamApi, type WorkspaceSettings, type NotificationPreferences } from "@/lib/team-api";
import { ApiCredentials } from "@/components/admin/api-credentials";
import { SourceApproval } from "@/components/admin/source-approval";
import { PageSpeedCredentials } from "@/components/admin/pagespeed-credentials";
import { GeminiCredentials } from "@/components/admin/gemini-credentials";
import { ProspectProviders } from "@/components/admin/prospect-providers";

const card = "rounded-xl border bg-white p-5 sm:p-6";

export function WorkspaceSettingsPage({ policy = false }: { policy?: boolean }) {
  const query = useQuery({ queryKey: ["workspace-settings"], queryFn: async ({ signal }) => {
    const [workspace, prefs] = await Promise.all([teamApi.workspace(signal), teamApi.preferences(signal)]);
    return { workspace: workspace.data, preferences: prefs.data };
  } });
  if (query.isPending) return <div className={`${card} text-sm`}>Loading workspace settings…</div>;
  if (query.error || !query.data) return <div className={card}><p role="alert" className="text-sm text-red-700">{query.error?.message ?? "Settings unavailable."}</p><Button className="mt-4" onClick={() => void query.refetch()}>Retry</Button></div>;
  return <><WorkspaceSettingsEditor key={query.data.workspace.id} initial={query.data} policy={policy} />{!policy && <div className="space-y-5 pb-8"><ApiCredentials /><ProspectProviders /><SourceApproval /><PageSpeedCredentials /><GeminiCredentials /></div>}</>;
}

function WorkspaceSettingsEditor({ initial, policy }: { initial: { workspace: WorkspaceSettings; preferences: NotificationPreferences }; policy: boolean }) {
  const queryClient = useQueryClient();
  const [settings, setSettings] = useState(initial.workspace);
  const [preferences, setPreferences] = useState(initial.preferences);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  async function save(event: React.FormEvent) {
    event.preventDefault(); if (!settings) return;
    setSaving(true); setError("");
    try { const result = await teamApi.updateWorkspace(settings); setSettings(result.data); await queryClient.invalidateQueries({ queryKey: ["workspace-settings"] }); await queryClient.invalidateQueries({ queryKey: ["usage"] }); toast.success("Workspace settings saved."); }
    catch (cause) { setError(cause instanceof Error ? cause.message : "Could not save settings."); }
    finally { setSaving(false); }
  }

  async function setPreference(key: keyof NotificationPreferences, value: boolean) {
    try { const result = await teamApi.updatePreferences({ [key]: value }); setPreferences(result.data); await queryClient.invalidateQueries({ queryKey: ["workspace-settings"] }); toast.success("Notification preference saved."); }
    catch (cause) { toast.error(cause instanceof Error ? cause.message : "Could not save preference."); }
  }

  return <div className="space-y-6 pb-8"><header><p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#2d8387]">Administration</p><h1 className="mt-2 text-3xl font-semibold text-[#123c43]">{policy ? "Workspace policy" : "Settings"}</h1><p className="mt-2 text-sm text-muted-foreground">Changes are stored in the shared workspace.</p></header><form onSubmit={save} className="grid gap-5 xl:grid-cols-2"><section className={card}><h2 className="font-semibold text-[#123c43]">Workspace</h2><div className="mt-5 space-y-4"><label className="block text-sm font-medium">Workspace name<Input className="mt-1" value={settings.name} onChange={(event) => setSettings({ ...settings, name: event.target.value })} minLength={2} maxLength={160} required /></label><label className="block text-sm font-medium">Timezone<select className="mt-1 h-10 w-full rounded-lg border px-3" value={settings.timezone} onChange={(event) => setSettings({ ...settings, timezone: event.target.value })}><option value="Asia/Kolkata">Asia/Kolkata</option><option value="UTC">UTC</option><option value="Europe/London">Europe/London</option></select></label></div></section><section className={card}><h2 className="font-semibold text-[#123c43]">Security and retention</h2><div className="mt-5 grid gap-4 sm:grid-cols-2"><label className="text-sm font-medium">Session minutes<Input className="mt-1" type="number" min={5} max={1440} value={settings.session_minutes} onChange={(event) => setSettings({ ...settings, session_minutes: Number(event.target.value) })} /></label><label className="text-sm font-medium">Retention days<Input className="mt-1" type="number" min={1} max={3650} value={settings.retention_days} onChange={(event) => setSettings({ ...settings, retention_days: Number(event.target.value) })} /></label></div><label className="mt-4 flex items-center gap-2 text-sm"><input type="checkbox" checked={settings.require_outreach_approval} onChange={(event) => setSettings({ ...settings, require_outreach_approval: event.target.checked })} /> Require outreach approval</label></section><section className={card}><h2 className="font-semibold text-[#123c43]">Budget</h2><label className="mt-5 block text-sm font-medium">Monthly budget<Input className="mt-1" type="number" min={0} step="0.01" value={settings.monthly_budget} onChange={(event) => setSettings({ ...settings, monthly_budget: event.target.value })} /></label></section><section className={card}><h2 className="font-semibold text-[#123c43]">Workspace notifications</h2><div className="mt-5 space-y-3"><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={settings.daily_digest} onChange={(event) => setSettings({ ...settings, daily_digest: event.target.checked })} /> Daily digest</label><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={settings.overdue_alerts} onChange={(event) => setSettings({ ...settings, overdue_alerts: event.target.checked })} /> Overdue alerts</label></div></section>{error && <p role="alert" className="text-sm text-red-700 xl:col-span-2">{error}</p>}<div className="xl:col-span-2"><Button type="submit" disabled={saving}>{saving ? "Saving…" : "Save workspace settings"}</Button></div></form>{preferences && <section className={card}><h2 className="font-semibold text-[#123c43]">My notification preferences</h2><div className="mt-4 flex flex-wrap gap-6">{([['due_follow_ups','Due follow-ups'],['run_results','Discovery results'],['assignments','Assignments']] as const).map(([key,label]) => <label key={key} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={preferences[key]} onChange={(event) => void setPreference(key, event.target.checked)} />{label}</label>)}</div></section>}</div>;
}


