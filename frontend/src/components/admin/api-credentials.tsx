"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { apiRequest, apiErrorMessage } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { toast } from "sonner";

type Provider = { configured: boolean; status: string; monthly_request_cap: number | null; monthly_credit_cap: number | null; estimated_cost_per_credit: string };

export function ApiCredentials() {
  const client = useQueryClient();
  const query = useQuery({ queryKey: ["providers"], queryFn: () => apiRequest<{ data: Provider[] }>("/discovery/providers") });
  const provider = query.data?.data[0];
  const [requests, setRequests] = useState<string | null>(null);
  const [credits, setCredits] = useState<string | null>(null);
  const [cost, setCost] = useState<string | null>(null);
  const [apiKey, setApiKey] = useState("");
  const [enabled, setEnabled] = useState<boolean | null>(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  async function save(event: React.FormEvent) {
    event.preventDefault();
    setSaving(true); setError("");
    try {
      await apiRequest("/discovery/providers/geoapify", { method: "PATCH", body: JSON.stringify({
        enabled: enabled ?? (provider?.status === "connected"),
        monthly_request_cap: Number(requests ?? provider?.monthly_request_cap ?? 1000),
        monthly_credit_cap: Number(credits ?? provider?.monthly_credit_cap ?? 3000),
        estimated_cost_per_credit: Number(cost ?? (Number(provider?.estimated_cost_per_credit) > 0 ? provider?.estimated_cost_per_credit : "0.01")),
        ...(apiKey.trim() ? { api_key: apiKey.trim() } : {}),
      }) });
      setApiKey("");
      await Promise.all(["providers", "integration-status", "usage"].map((name) => client.invalidateQueries({ queryKey: [name] })));
      toast.success("Geoapify settings saved.");
    } catch (cause) { setError(apiErrorMessage(cause, "Could not save API settings.")); }
    finally { setSaving(false); }
  }

  return <section className="rounded-xl border bg-white p-5 sm:p-6">
    <h2 className="font-semibold text-[#123c43]">API credentials</h2>
    <p className="mt-1 text-sm text-muted-foreground">Geoapify powers live lead discovery. Admins can save its API key to the server.</p>
    {query.isPending ? <p className="mt-4 text-sm">Loading provider settings…</p> : query.error ? <p className="mt-4 text-sm text-red-700" role="alert">Could not load provider settings. <button className="underline" onClick={() => void query.refetch()}>Retry</button></p> : <form onSubmit={save} className="mt-5 grid gap-4 sm:grid-cols-2">
      <p className="text-sm sm:col-span-2">Environment key: <strong>{provider?.configured ? "Configured" : "Missing"}</strong></p>
      <label className="text-sm font-medium sm:col-span-2">Geoapify API key<Input className="mt-1" type="password" autoComplete="new-password" value={apiKey} onChange={(event) => setApiKey(event.target.value)} minLength={10} maxLength={256} placeholder={provider?.configured ? "Leave blank to keep the saved key" : "Enter your Geoapify API key"} /><small className="mt-1 block font-normal text-muted-foreground">Saved to backend/.env. The saved key is never returned to this page.</small></label>
      <label className="text-sm font-medium">Monthly request cap<Input className="mt-1" type="number" min={1} value={requests ?? provider?.monthly_request_cap ?? 1000} onChange={(event) => setRequests(event.target.value)} required /><small className="mt-1 block font-normal text-muted-foreground">Default: 1,000 requests.</small></label>
      <label className="text-sm font-medium">Monthly credit cap<Input className="mt-1" type="number" min={1} value={credits ?? provider?.monthly_credit_cap ?? 3000} onChange={(event) => setCredits(event.target.value)} required /><small className="mt-1 block font-normal text-muted-foreground">Default: 3,000 credits.</small></label>
      <label className="text-sm font-medium">Estimated cost per credit<Input className="mt-1" type="number" min="0.0001" step="0.0001" value={cost ?? (Number(provider?.estimated_cost_per_credit) > 0 ? provider?.estimated_cost_per_credit : "0.01")} onChange={(event) => setCost(event.target.value)} /></label>
      <label className="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" checked={enabled ?? provider?.status === "connected"} onChange={(event) => setEnabled(event.target.checked)} /> Enable discovery</label>
      {error && <p className="text-sm text-red-700 sm:col-span-2" role="alert">{error}</p>}
      <div className="sm:col-span-2"><Button type="submit" disabled={saving}>{saving ? "Saving…" : "Save API settings"}</Button></div>
    </form>}
  </section>;
}
