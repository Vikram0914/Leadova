"use client";

import { useState } from "react";
import { useMutation } from "@tanstack/react-query";
import { apiRequest } from "@/lib/api";
import { FormError, State, card, field, primary, secondary, title, useRecord, useRefresh } from "./shared";

type Signal = { id: string; signal_type: string; source_url: string; source_name: string; license_reference: string; observed_on: string; evidence_note: string; confidence: string };

export function IntentSignals({ businessId }: { businessId: string }) {
  const query = useRecord<Signal[]>("intent-signals", `/businesses/${businessId}/intent-signals`);
  const refresh = useRefresh();
  const [open, setOpen] = useState(false);
  const [type, setType] = useState("hiring-marketing");
  const [url, setUrl] = useState("");
  const [sourceName, setSourceName] = useState("");
  const [permission, setPermission] = useState("");
  const [observed, setObserved] = useState("");
  const [note, setNote] = useState("");
  const [confidence, setConfidence] = useState("medium");
  const save = useMutation({
    mutationFn: () => apiRequest(`/businesses/${businessId}/intent-signals`, { method: "POST", body: JSON.stringify({ signal_type: type, source_url: url, source_name: sourceName, license_reference: permission, observed_on: observed, evidence_note: note, confidence }) }),
    onSuccess: async () => { setOpen(false); setNote(""); await refresh(["intent-signals", "activities"]); },
  });
  return <section className={card}><div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="font-semibold">Intent signals</h2><p className="mt-1 text-sm text-[#5f7273]">Dated observations with a source. Staff review these before using them in sales.</p></div><button className={secondary} onClick={() => setOpen(!open)}>{open ? "Cancel" : "Add signal"}</button></div>
    {open && <form className="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}><label className="text-sm">Signal<select className={field + " mt-1"} value={type} onChange={(e) => setType(e.target.value)}><option value="hiring-marketing">Hiring for marketing</option><option value="new-outlet">New outlet</option><option value="new-registration">New registration</option></select></label><label className="text-sm">Observed on<input className={field + " mt-1"} type="date" max={new Date().toISOString().slice(0, 10)} required value={observed} onChange={(e) => setObserved(e.target.value)} /></label><label className="text-sm">Source name<input className={field + " mt-1"} required maxLength={160} value={sourceName} onChange={(e) => setSourceName(e.target.value)} placeholder="Business website or permitted registry" /></label><label className="text-sm">Source URL<input className={field + " mt-1"} type="url" required value={url} onChange={(e) => setUrl(e.target.value)} placeholder="https://" /></label><label className="text-sm">Permission or license reference<input className={field + " mt-1"} required maxLength={255} value={permission} onChange={(e) => setPermission(e.target.value)} placeholder="Public business website or license URL" /></label><label className="text-sm">Confidence<select className={field + " mt-1"} value={confidence} onChange={(e) => setConfidence(e.target.value)}><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option></select></label><label className="text-sm sm:col-span-2">Evidence note<textarea className={field + " mt-1 min-h-20"} required minLength={20} maxLength={2000} value={note} onChange={(e) => setNote(e.target.value)} placeholder="Describe the dated evidence and why it suggests buying intent." /></label><div className="sm:col-span-2"><FormError error={save.error} /><button className={primary} disabled={save.isPending}>Save signal</button></div></form>}
    <div className="mt-4 space-y-3">{query.isPending || query.error ? <State loading={query.isPending} error={query.error} retry={() => void query.refetch()} /> : query.data?.length ? query.data.map((s) => <article className="rounded-lg border p-3 text-sm" key={s.id}><div className="flex flex-wrap items-center justify-between gap-2"><strong>{title(s.signal_type)}</strong><span className="text-[#5f7273]">{s.observed_on} · {title(s.confidence)} confidence</span></div><p className="mt-2">{s.evidence_note}</p><p className="mt-2 text-xs text-[#5f7273]">{s.source_name} · {s.license_reference} · <a className="text-[#126b79] underline" href={s.source_url} target="_blank" rel="noreferrer">View source</a></p></article>) : <p className="text-sm text-[#5f7273]">No intent signals recorded.</p>}</div>
  </section>;
}
