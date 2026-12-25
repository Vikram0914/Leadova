"use client";

import { useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { apiRequest, apiErrorMessage } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";

const profiles = {
  geoapify: { host: "www.openstreetmap.org", license: "OpenStreetMap ODbL 1.0; Geoapify Places", terms: "https://www.geoapify.com/terms-and-conditions/", fields: "name,industry,area,city,state,country,pin,full_address,website,phone,email" },
  overture: { host: "docs.overturemaps.org", license: "", terms: "https://docs.overturemaps.org/attribution/", fields: "name,industry,area,city,state,country,pin,full_address,website,phone,email" },
  twilio: { host: "www.twilio.com", license: "", terms: "https://www.twilio.com/en-us/legal/tos", fields: "line_type" },
  builtwith: { host: "api.builtwith.com", license: "BuiltWith Data Licence", terms: "https://builtwith.com/data-licensing", fields: "technology" },
  hunter: { host: "api.hunter.io", license: "", terms: "https://hunter.io/terms-of-service/", fields: "email" },
  "business-website": { host: "", license: "Public business website; robots checked", terms: "", fields: "phone,email,website-form,social" },
  "operator-licensed": { host: "", license: "", terms: "", fields: "name,industry,area,city,website,phone,email" },
} as const;
type Provider = keyof typeof profiles;

export function SourceApproval() {
  const client = useQueryClient();
  const [provider, setProvider] = useState<Provider>("geoapify");
  const [host, setHost] = useState<string>(profiles.geoapify.host);
  const [license, setLicense] = useState<string>(profiles.geoapify.license);
  const [terms, setTerms] = useState<string>(profiles.geoapify.terms);
  const [fields, setFields] = useState<string>(profiles.geoapify.fields);
  const [retention, setRetention] = useState("365");
  const [expires, setExpires] = useState(() => { const date = new Date(); date.setFullYear(date.getFullYear() + 1); return date.toISOString().slice(0, 10); });
  const [minExpiry] = useState(() => new Date(Date.now() + 86400000).toISOString().slice(0, 10));
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  function choose(value: Provider) { const profile = profiles[value]; setProvider(value); setHost(profile.host); setLicense(profile.license); setTerms(profile.terms); setFields(profile.fields); setMessage(""); }
  async function submit(event: React.FormEvent) {
    event.preventDefault(); setBusy(true); setError(""); setMessage("");
    try {
      await apiRequest("/discovery/storage-approvals", { method: "POST", body: JSON.stringify({
        provider_key: provider, source_host: host.trim().toLowerCase(), license_reference: license.trim(), terms_url: terms.trim(),
        allowed_fields: fields.split(",").map((item) => item.trim()).filter(Boolean), retention_days: Number(retention),
        review_note: note.trim(), expires_at: new Date(`${expires}T23:59:59Z`).toISOString(),
      }) });
      setMessage("Source review recorded. The approved fields and period now apply to future imports.");
      await client.invalidateQueries({ queryKey: ["providers"] });
    } catch (cause) { setError(apiErrorMessage(cause, "Could not save source review.")); }
    finally { setBusy(false); }
  }
  return <section className="rounded-xl border bg-white p-5 sm:p-6"><h2 className="font-semibold text-[#123c43]">Source storage review</h2><p className="mt-1 text-sm text-muted-foreground">Record a provider-specific review of permitted fields, terms, and retention before importing data. Check the current terms and license for your plan first.</p><form className="mt-5 grid gap-4 sm:grid-cols-2" onSubmit={submit}>
    <label className="text-sm font-medium">Provider<select className="mt-1 h-10 w-full rounded-md border px-3" value={provider} onChange={(e) => choose(e.target.value as Provider)}>{Object.keys(profiles).map((key) => <option key={key} value={key}>{key}</option>)}</select></label>
    <label className="text-sm font-medium">Source host<Input className="mt-1" value={host} onChange={(e) => setHost(e.target.value)} required placeholder="www.openstreetmap.org" /></label>
    <label className="text-sm font-medium">License reference<Input className="mt-1" value={license} onChange={(e) => setLicense(e.target.value)} required /></label>
    <label className="text-sm font-medium">Terms URL<Input className="mt-1" type="url" value={terms} onChange={(e) => setTerms(e.target.value)} required /></label>
    <label className="text-sm font-medium sm:col-span-2">Allowed fields, comma separated<Input className="mt-1" value={fields} onChange={(e) => setFields(e.target.value)} required /></label>
    <label className="text-sm font-medium">Retention days<Input className="mt-1" type="number" min="1" max="3650" value={retention} onChange={(e) => setRetention(e.target.value)} required /></label>
    <label className="text-sm font-medium">Review expires on<Input className="mt-1" type="date" min={minExpiry} value={expires} onChange={(e) => setExpires(e.target.value)} required /></label>
    <label className="text-sm font-medium sm:col-span-2">Review note<textarea className="mt-1 min-h-24 w-full rounded-md border p-3" minLength={20} maxLength={2000} value={note} onChange={(e) => setNote(e.target.value)} required placeholder="Describe the plan, fields, reuse rights, attribution, and any restrictions you checked." /></label>
    {error && <p role="alert" className="text-sm text-red-700 sm:col-span-2">{error}</p>}{message && <p role="status" className="text-sm text-[#1d5659] sm:col-span-2">{message}</p>}
    <div className="sm:col-span-2"><Button type="submit" disabled={busy}>{busy ? "Saving…" : "Record source review"}</Button></div>
  </form></section>;
}
