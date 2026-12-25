"use client";
import { Button } from "@/components/ui/button";
export default function WorkspaceError({ reset }: { error: Error; reset: () => void }) { return <div role="alert" className="rounded-xl border bg-white p-8"><p className="text-sm font-medium text-[#a84e45]">Workspace error</p><h1 className="mt-2 text-2xl font-semibold text-[#123c43]">This view could not load</h1><p className="mt-2 text-sm text-muted-foreground">Try loading it again. Your saved records remain in the workspace.</p><Button className="mt-6" onClick={reset}>Try again</Button></div>; }

