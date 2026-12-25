import { AppShell } from "@/components/layout/app-shell";
export default function WorkspaceLayout({ children }: Readonly<{ children: React.ReactNode }>) { return <><a href="#main-content" className="sr-only fixed left-3 top-3 z-50 rounded-lg bg-white px-4 py-2 text-sm font-medium text-[#123c43] shadow focus:not-sr-only">Skip to main content</a><AppShell>{children}</AppShell></>; }
