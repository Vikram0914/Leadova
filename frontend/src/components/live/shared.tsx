"use client";

import Link from "next/link";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { apiRequest, ApiError } from "@/lib/api";

export type Page<T> = { data: T[]; meta: { page: number; per_page: number; total: number; last_page: number } };
export type RecordValue = string | number | boolean | null | undefined;
export const title = (value: string) => value.replaceAll("_", " ").replaceAll("-", " ").replace(/\b\w/g, (c) => c.toUpperCase());
export const dateTime = (value: string | null | undefined) => value ? new Date(value).toLocaleString() : "—";
export const card = "motion-surface rounded-xl border border-[#e1e8e5] bg-white p-5";
export const field = "h-10 w-full rounded-lg border border-[#d7e5e2] bg-white px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-[#167d8d]";
export const primary = "pressable inline-flex h-10 items-center justify-center rounded-lg bg-[#0f3234] px-4 text-sm font-semibold text-white hover:bg-[#1c5659] disabled:opacity-50";
export const secondary = "pressable inline-flex h-10 items-center justify-center rounded-lg border border-[#d7e5e2] bg-white px-4 text-sm font-medium text-[#123c43] hover:bg-[#f1f8f7] disabled:opacity-50";

export function useRecord<T>(key: string, path: string) {
  return useQuery({ queryKey: [key, path], queryFn: ({ signal }) => apiRequest<{ data: T }>(path, { signal }).then((r) => r.data) });
}
export function usePage<T>(key: string, path: string) {
  return useQuery({ queryKey: [key, path], queryFn: ({ signal }) => apiRequest<Page<T>>(path, { signal }) });
}
export function useRefresh() {
  const client = useQueryClient();
  return (keys: string[]) => Promise.all(keys.map((key) => client.invalidateQueries({ queryKey: [key] })));
}
export function State({ loading, error, empty, emptyText = "No records yet.", retry, action }: { loading?: boolean; error?: unknown; empty?: boolean; emptyText?: string; retry?: () => void; action?: { href: string; label: string } }) {
  if (loading) return <div className={card} role="status">Loading records…</div>;
  if (error) return <div className="rounded-xl border border-red-200 bg-red-50 p-5 text-sm text-red-800" role="alert">{error instanceof Error ? error.message : "Could not load records."}{retry && <button className="ml-3 underline" onClick={retry}>Retry</button>}</div>;
  if (empty) return <div className={card}><p className="text-sm text-[#5f7273]">{emptyText}</p>{action && <Link className={`${primary} mt-4`} href={action.href}>{action.label}</Link>}</div>;
  return null;
}
export function Pagination({ page, last, total, setPage }: { page: number; last: number; total: number; setPage: (page: number) => void }) {
  return <div className="flex items-center justify-between border-t border-[#e1e8e5] px-5 py-3 text-sm text-[#5f7273]"><span>{total} records · Page {page} of {Math.max(1, last)}</span><div className="flex gap-2"><button className={secondary} disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button><button className={secondary} disabled={page >= last} onClick={() => setPage(page + 1)}>Next</button></div></div>;
}
export function PageHeading({ title: heading, description, action }: { title: string; description: string; action?: React.ReactNode }) {
  return <header data-motion className="mb-6 flex flex-wrap items-start justify-between gap-4"><div><h1 className="font-heading text-3xl font-semibold tracking-tight text-[#123c43]">{heading}</h1><p className="mt-1 text-sm text-[#5f7273]">{description}</p></div>{action}</header>;
}
export function FormError({ error }: { error: unknown }) {
  if (!error) return null;
  return <div className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"><p>{error instanceof Error ? error.message : "The action failed."}</p>{error instanceof ApiError && error.fields && <ul className="mt-2 list-disc pl-5">{Object.entries(error.fields).flatMap(([name, messages]) => messages.map((message) => <li key={`${name}:${message}`}>{name.replaceAll("_", " ")}: {message}</li>))}</ul>}</div>;
}
