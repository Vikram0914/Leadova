import Link from "next/link";
import { Button } from "@/components/ui/button";
export default function NotFound() { return <main className="mx-auto flex min-h-screen max-w-xl flex-col justify-center px-6"><p className="text-sm font-medium text-[#167d8d]">Page unavailable</p><h1 className="mt-3 text-3xl font-semibold text-[#123c43]">We could not find that page</h1><p className="mt-3 text-sm leading-6 text-muted-foreground">The address may have changed, or the record may not exist in this workspace.</p><Button className="mt-7 w-fit" render={<Link href="/dashboard" />}>Return to overview</Button></main>; }

