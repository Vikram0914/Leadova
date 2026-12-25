"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { apiRequest, apiErrorMessage } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { toast } from "sonner";

type Status = {
  configured: boolean;
  key_configured: boolean;
  enabled: boolean;
  available: boolean;
  model: string;
  daily_request_cap: number;
  input_price_per_1000: number;
  output_price_per_1000: number;
};

export function GeminiCredentials() {
  const client = useQueryClient();
  const query = useQuery({ queryKey: ["gemini-integration"], queryFn: ({ signal }) => apiRequest<{ data: Status }>("/integrations/gemini", { signal }) });
  const [model, setModel] = useState<string | null>(null);
  const [apiKey, setApiKey] = useState("");
  const [daily, setDaily] = useState<string | null>(null);
  const [inputPrice, setInputPrice] = useState<string | null>(null);
  const [outputPrice, setOutputPrice] = useState<string | null>(null);
  const [enabled, setEnabled] = useState<boolean | null>(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const current = query.data?.data;

  async function save(event: React.FormEvent) {
    event.preventDefault();
    setError("");
    const pastedKey = apiKey.trim().replace(/^GEMINI_API_KEY\s*=\s*/i, "").trim().replace(/^['"]|['"]$/g, "");
    if (pastedKey && !/^[A-Za-z0-9._-]{10,256}$/.test(pastedKey)) {
      setError("Enter only the Gemini API key value. Letters, numbers, dots, underscores, and hyphens are allowed; remove spaces and other characters.");
      return;
    }
    setSaving(true);
    try {
      await apiRequest("/integrations/gemini", { method: "PATCH", body: JSON.stringify({
        enabled: enabled ?? current?.enabled ?? false,
        model: (model ?? current?.model ?? "").trim(),
        daily_request_cap: Number(daily ?? current?.daily_request_cap ?? 20),
        input_price_per_1000: Number(inputPrice ?? current?.input_price_per_1000 ?? 0),
        output_price_per_1000: Number(outputPrice ?? current?.output_price_per_1000 ?? 0),
        ...(pastedKey ? { api_key: pastedKey } : {}),
      }) });
      setApiKey("");
      await client.invalidateQueries({ queryKey: ["gemini-integration"] });
      toast.success("Gemini settings saved.");
    } catch (cause) { setError(apiErrorMessage(cause, "Could not save Gemini settings.")); }
    finally { setSaving(false); }
  }

  return <section className="rounded-xl border bg-white p-5 sm:p-6">
    <div className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="font-semibold text-[#123c43]">Google Gemini</h2><p className="mt-1 text-sm text-muted-foreground">Advisory interpretation of stored evidence. Gemini does not set opportunity scores.</p></div>{current && <span className={`rounded-full px-3 py-1 text-xs font-semibold ${current.available ? "bg-[#e3f2ec] text-[#1d5659]" : "bg-amber-50 text-amber-900"}`}>{current.available ? "Configured" : "Setup required"}</span>}</div>
    {query.isPending ? <p className="mt-4 text-sm">Loading Gemini settings…</p> : query.error ? <p className="mt-4 text-sm text-red-700" role="alert">Could not load Gemini settings. <button className="underline" onClick={() => void query.refetch()}>Retry</button></p> : <form onSubmit={save} className="mt-5 grid gap-4 sm:grid-cols-2">
      <p className="text-sm sm:col-span-2">Environment key: <strong>{current?.key_configured ? "Configured" : "Missing"}</strong>.</p>
      <label className="text-sm font-medium sm:col-span-2">Gemini API key<Input className="mt-1" type="password" autoComplete="new-password" minLength={10} maxLength={256} value={apiKey} onChange={(event) => setApiKey(event.target.value)} placeholder={current?.key_configured ? "Leave blank to keep the saved key" : "Paste your Gemini API key"} /><small className="mt-1 block font-normal text-muted-foreground">Paste the actual key, or a GEMINI_API_KEY=... line. Dots in the key are supported. Saved to backend/.env and never returned to this page.</small></label>
      <label className="text-sm font-medium sm:col-span-2">Model ID<Input className="mt-1" value={model ?? current?.model ?? ""} onChange={(event) => setModel(event.target.value)} placeholder="Enter the model enabled for your account" required pattern="[a-zA-Z0-9._-]{3,100}" /><small className="mt-1 block font-normal text-muted-foreground">Use a model available to your Gemini API account.</small></label>
      <label className="text-sm font-medium">Daily interpretation limit<Input className="mt-1" type="number" min={1} max={10000} value={daily ?? current?.daily_request_cap ?? 20} onChange={(event) => setDaily(event.target.value)} required /><small className="mt-1 block font-normal text-muted-foreground">Default: 20 interpretations per day. Adjust to your budget.</small></label>
      <label className="text-sm font-medium">Estimated input cost per 1,000 tokens (INR)<Input className="mt-1" type="number" min="0.000001" step="0.000001" value={inputPrice ?? current?.input_price_per_1000 ?? ""} onChange={(event) => setInputPrice(event.target.value)} required /></label>
      <label className="text-sm font-medium">Estimated output cost per 1,000 tokens (INR)<Input className="mt-1" type="number" min="0.000001" step="0.000001" value={outputPrice ?? current?.output_price_per_1000 ?? ""} onChange={(event) => setOutputPrice(event.target.value)} required /></label>
      <label className="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" checked={enabled ?? current?.enabled ?? false} onChange={(event) => setEnabled(event.target.checked)} /> Enable interpretations</label>
      <p className="text-xs text-muted-foreground sm:col-span-2">These are budget estimates. A positive workspace monthly budget is also required. Automated AI discovery remains disabled.</p>
      {error && <p className="text-sm text-red-700 sm:col-span-2" role="alert">{error}</p>}
      <div className="sm:col-span-2"><Button type="submit" disabled={saving}>{saving ? "Saving…" : "Save Gemini settings"}</Button></div>
    </form>}
  </section>;
}
