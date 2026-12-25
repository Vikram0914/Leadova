"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { apiErrorMessage, apiRequest } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { toast } from "sonner";

type Provider = { key: string; name: string; purpose: string; configured: boolean; enabled: boolean; daily_request_cap?: number | null; monthly_request_cap?: number | null; estimated_cost_per_request?: string | null; message?: string };

function ProviderEditor({ provider }: { provider: Provider }) {
  const client = useQueryClient();
  const [key, setKey] = useState("");
  const [sid, setSid] = useState("");
  const [token, setToken] = useState("");
  const [enabled, setEnabled] = useState<boolean | null>(null);
  const [daily, setDaily] = useState<string | null>(null);
  const [monthly, setMonthly] = useState<string | null>(null);
  const [cost, setCost] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  async function save(event: React.FormEvent) {
    event.preventDefault(); setSaving(true); setError("");
    try {
      await apiRequest(`/integrations/prospect-providers/${provider.key}`, { method: "PATCH", body: JSON.stringify({
        enabled: enabled ?? provider.enabled,
        daily_request_cap: Number(daily ?? provider.daily_request_cap ?? 20),
        monthly_request_cap: Number(monthly ?? provider.monthly_request_cap ?? 200),
        estimated_cost_per_request: Number(cost ?? provider.estimated_cost_per_request ?? "0.01"),
        ...(provider.key === "twilio" ? { ...(sid.trim() ? { account_sid: sid.trim() } : {}), ...(token.trim() ? { auth_token: token.trim() } : {}) }
          : key.trim() ? { api_key: key.trim() } : {}),
      }) });
      setKey(""); setSid(""); setToken("");
      await client.invalidateQueries({ queryKey: ["prospect-providers"] });
      toast.success(`${provider.name} settings saved.`);
    } catch (cause) { setError(apiErrorMessage(cause, "Could not save provider settings.")); }
    finally { setSaving(false); }
  }

  return <form onSubmit={save} className="min-w-0 rounded-xl border bg-white p-5 sm:p-6">
    <div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0 flex-1"><h3 className="font-semibold text-[#123c43]">{provider.name}</h3><p className="mt-1 text-sm text-muted-foreground">{provider.purpose}</p></div><span className="shrink-0 rounded-full bg-[#e3f2ec] px-2.5 py-1 text-xs font-medium text-[#1d5659]">{provider.configured ? "Key configured" : "Key missing"}</span></div>
    <div className="mt-4 grid gap-4 sm:grid-cols-2">
      {provider.key === "twilio" ? <><label className="text-sm font-medium">Account SID<Input className="mt-1" type="password" autoComplete="new-password" value={sid} onChange={(e) => setSid(e.target.value)} placeholder="Leave blank to keep saved SID" /></label><label className="text-sm font-medium">Auth token<Input className="mt-1" type="password" autoComplete="new-password" value={token} onChange={(e) => setToken(e.target.value)} placeholder="Leave blank to keep saved token" /></label></> : <label className="text-sm font-medium sm:col-span-2">API key<Input className="mt-1" type="password" autoComplete="new-password" value={key} onChange={(e) => setKey(e.target.value)} placeholder="Leave blank to keep the saved key" /></label>}
      <label className="text-sm font-medium">Daily request cap<Input className="mt-1" type="number" min="1" max="10000" value={daily ?? provider.daily_request_cap ?? 20} onChange={(e) => setDaily(e.target.value)} required /><small className="mt-1 block font-normal text-muted-foreground">Default: 20 requests per day.</small></label>
      <label className="text-sm font-medium">Monthly request cap<Input className="mt-1" type="number" min="1" max="100000" value={monthly ?? provider.monthly_request_cap ?? 200} onChange={(e) => setMonthly(e.target.value)} required /><small className="mt-1 block font-normal text-muted-foreground">Default: 200 requests per month.</small></label>
      <label className="text-sm font-medium">Estimated cost per request (INR)<Input className="mt-1" type="number" min="0.0001" max="9999" step="0.0001" value={cost ?? provider.estimated_cost_per_request ?? "0.01"} onChange={(e) => setCost(e.target.value)} required /></label>
      <label className="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" checked={enabled ?? provider.enabled} onChange={(e) => setEnabled(e.target.checked)} /> Enable provider</label>
      {error && <p className="text-sm text-red-700 sm:col-span-2" role="alert">{error}</p>}
      <div className="sm:col-span-2"><Button type="submit" disabled={saving}>{saving ? "Saving…" : `Save ${provider.name} settings`}</Button></div>
    </div>
    <p className="mt-3 text-xs text-muted-foreground">Credentials are saved to backend/.env and never returned to this page. Approve the provider’s storage terms below before running enrichment. Costs are estimates until reconciled with an invoice.</p>
  </form>;
}

export function ProspectProviders() {
  const query = useQuery({ queryKey: ["prospect-providers"], queryFn: () => apiRequest<{ data: Provider[] }>("/integrations/prospect-providers") });
  return <section className="space-y-4"><header><h2 className="text-lg font-semibold text-[#123c43]">Additional lead providers</h2><p className="mt-1 text-sm text-muted-foreground">Mobile checks, technology evidence, and business email enrichment. Provider results are reviewed before outreach.</p></header>
    {query.isPending ? <p className="text-sm">Loading providers…</p> : query.error ? <p className="text-sm text-red-700" role="alert">{apiErrorMessage(query.error, "Providers unavailable.")} <button className="underline" onClick={() => void query.refetch()}>Retry</button></p> : <><div className="grid gap-4 xl:grid-cols-2">{query.data?.data.filter((item) => ["twilio", "builtwith", "hunter"].includes(item.key)).map((item) => <ProviderEditor key={item.key} provider={item} />)}</div>{query.data?.data.filter((item) => ["overture", "foursquare"].includes(item.key)).map((item) => <p key={item.key} className="rounded-xl border bg-white p-5 text-sm"><strong>{item.name}:</strong> {item.message}</p>)}</>}
  </section>;
}
