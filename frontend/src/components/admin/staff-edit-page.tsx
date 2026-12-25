"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { ArrowLeft, KeyRound, ShieldCheck, UserRound } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { ApiError } from "@/lib/api";
import { teamApi, type StaffRecord } from "@/lib/team-api";
import type { Role } from "@/types/domain";

const selectClass = "mt-1 h-10 w-full rounded-lg border border-[#d7e5e2] bg-white px-3 text-sm";

export function StaffEditPage({ id }: { id: string }) {
  const query = useQuery({ queryKey: ["staff-detail", id], queryFn: ({ signal }) => teamApi.get(id, signal) });
  if (query.isPending) return <div className="rounded-xl border bg-white p-8 text-sm">Loading staff member…</div>;
  if (query.error || !query.data) return <div className="rounded-xl border bg-white p-8"><p role="alert">{query.error?.message ?? "Staff member unavailable."}</p><Button className="mt-4" onClick={() => void query.refetch()}>Retry</Button></div>;
  return <StaffEditForm key={query.data.data.id} id={id} member={query.data.data} />;
}

function StaffEditForm({ id, member }: { id: string; member: StaffRecord }) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [form, setForm] = useState({ name: member.name, email: member.email, mobile: member.mobile ?? "", role: member.role as Role, status: member.status, password: "", password_confirmation: "" });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");

  async function save(event: React.FormEvent) {
    event.preventDefault(); setError("");
    if (form.password !== form.password_confirmation) { setError("Passwords do not match."); return; }
    setSaving(true);
    try {
      await teamApi.update(id, { ...form, ...(form.password ? {} : { password: undefined, password_confirmation: undefined }) });
      await queryClient.invalidateQueries({ queryKey: ["staff"] }); await queryClient.invalidateQueries({ queryKey: ["staff-detail", id] }); await queryClient.invalidateQueries({ queryKey: ["breadcrumb"] });
      toast.success("Staff details saved."); router.push(`/team/${id}`);
    } catch (cause) { setError(cause instanceof ApiError ? cause.message : "Could not save staff."); }
    finally { setSaving(false); }
  }

  return <div className="mx-auto max-w-4xl space-y-5 pb-8"><Link href={`/team/${id}`} className="inline-flex items-center gap-2 text-sm font-medium text-[#126b79]"><ArrowLeft size={16} /> Staff details</Link><div><p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#2d8387]">Administration / People</p><h1 className="mt-2 text-3xl font-semibold text-[#123c43]">Edit {member.name}</h1></div><form onSubmit={save} className="space-y-5">
    <section className="rounded-xl border bg-white p-6"><h2 className="flex items-center gap-2 font-semibold text-[#123c43]"><UserRound size={18} /> Personal information</h2><div className="mt-5 grid gap-4 sm:grid-cols-2">{([['name','Full name'],['email','Work email'],['mobile','Mobile number']] as const).map(([key,label]) => <label key={key} className="text-sm font-medium">{label}<Input className="mt-1" type={key === 'email' ? 'email' : 'text'} value={form[key]} onChange={(event) => setForm({ ...form, [key]: event.target.value })} required={key !== 'mobile'} /></label>)}</div></section>
    <section className="rounded-xl border bg-white p-6"><h2 className="flex items-center gap-2 font-semibold text-[#123c43]"><ShieldCheck size={18} /> Access and status</h2><div className="mt-5 grid gap-4 sm:grid-cols-2"><label className="text-sm font-medium">Role<select className={selectClass} value={form.role} onChange={(event) => setForm({ ...form, role: event.target.value as Role })}><option value="staff">Staff</option><option value="admin">Admin</option></select></label><label className="text-sm font-medium">Status<select className={selectClass} value={form.status} onChange={(event) => setForm({ ...form, status: event.target.value as StaffRecord["status"] })}><option value="active">Active</option><option value="inactive">Inactive</option></select></label></div></section>
    <section className="rounded-xl border bg-white p-6"><h2 className="flex items-center gap-2 font-semibold text-[#123c43]"><KeyRound size={18} /> Password</h2><p className="mt-2 text-xs text-muted-foreground">Leave both fields blank to keep the current password. A new password needs at least 12 characters.</p><div className="mt-5 grid gap-4 sm:grid-cols-2"><label className="text-sm font-medium">New password<Input className="mt-1" type="password" autoComplete="new-password" minLength={12} value={form.password} onChange={(event) => setForm({ ...form, password: event.target.value })} /></label><label className="text-sm font-medium">Confirm password<Input className="mt-1" type="password" autoComplete="new-password" minLength={12} value={form.password_confirmation} onChange={(event) => setForm({ ...form, password_confirmation: event.target.value })} /></label></div></section>
    {error && <p role="alert" className="text-sm text-red-700">{error}</p>}<div className="flex justify-end gap-2"><Button type="button" variant="outline" render={<Link href={`/team/${id}`} />}>Cancel</Button><Button type="submit" disabled={saving}>{saving ? "Saving…" : "Save changes"}</Button></div>
  </form></div>;
}

