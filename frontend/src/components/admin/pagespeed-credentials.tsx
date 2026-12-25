"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { apiRequest, apiErrorMessage } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { toast } from "sonner";

type Status = { configured: boolean; enabled: boolean; available: boolean; last_checked_at: string | null };

export function PageSpeedCredentials() {
  const client = useQueryClient();
  const query = useQuery({ queryKey: ["pagespeed-integration"], queryFn: () => apiRequest<{ data: Status }>("/integrations/pagespeed") });
  const [enabled, setEnabled] = useState<boolean | null>(null);
  const [apiKey, setApiKey] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  async function save(event: React.FormEvent) {
    event.preventDefault();
    setSaving(true); setError("");
    try {
      await apiRequest("/integrations/pagespeed", { method: "PATCH", body: JSON.stringify({
        enabled: enabled ?? query.data?.data.enabled ?? false,
        ...(apiKey.trim() ? { api_key: apiKey.trim() } : {}),
      }) });
      setApiKey("");
      await client.invalidateQueries({ queryKey: ["pagespeed-integration"] });
      toast.success("PageSpeed settings saved.");
    } catch (cause) { setError(apiErrorMessage(cause, "Could not save PageSpeed settings.")); }
    finally { setSaving(false); }
  }

  return <section className="rounded-xl border bg-white p-5 sm:p-6">
    <h2 className="font-semibold text-[#123c43]">Google PageSpeed Insights</h2>
    <p className="mt-1 text-sm text-muted-foreground">Optional mobile performance and SEO scores on website audits. This does not search Google Maps or ad accounts.</p>
    {query.isPending ? <p className="mt-4 text-sm">Loading PageSpeed settings…</p> : query.error ? <p className="mt-4 text-sm text-red-700" role="alert">Could not load settings. <button className="underline" onClick={() => void query.refetch()}>Retry</button></p> : <form onSubmit={save} className="mt-5 space-y-4">
      <p className="text-sm">Environment key: <strong>{query.data?.data.configured ? "Configured" : "Missing"}</strong>.</p>
      <label className="block text-sm font-medium">PageSpeed API key<input className="mt-1 h-10 w-full rounded-lg border px-3" type="password" autoComplete="new-password" minLength={10} maxLength={256} value={apiKey} onChange={(event) => setApiKey(event.target.value)} placeholder={query.data?.data.configured ? "Leave blank to keep the saved key" : "Enter your PageSpeed API key"} /><small className="mt-1 block font-normal text-muted-foreground">Saved to backend/.env; never returned to this page.</small></label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={enabled ?? query.data?.data.enabled ?? false} onChange={(event) => setEnabled(event.target.checked)} /> Enable PageSpeed checks</label>
      {error && <p className="text-sm text-red-700" role="alert">{error}</p>}
      <Button type="submit" disabled={saving}>{saving ? "Saving…" : "Save PageSpeed settings"}</Button>
    </form>}
  </section>;
}
