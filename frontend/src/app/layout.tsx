import type { Metadata } from "next";
import { Bricolage_Grotesque, Instrument_Sans, Plus_Jakarta_Sans } from "next/font/google";
import { TooltipProvider } from "@/components/ui/tooltip";
import { Toaster } from "@/components/ui/sonner";
import { AuthProvider } from "@/lib/auth-context";
import { QueryProvider } from "@/lib/query-provider";
import "./globals.css";

const bricolage = Bricolage_Grotesque({ variable: "--font-bricolage", subsets: ["latin"] });
const instrument = Instrument_Sans({ variable: "--font-instrument", subsets: ["latin"] });
const jakarta = Plus_Jakarta_Sans({ variable: "--font-jakarta", subsets: ["latin"] });
export const metadata: Metadata = { title: "Leadova | Opportunity workspace", description: "Evidence-backed business opportunities for the Leadova team." };
export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="en" className={`${bricolage.variable} ${instrument.variable} ${jakarta.variable}`}><body><QueryProvider><AuthProvider><TooltipProvider>{children}</TooltipProvider></AuthProvider></QueryProvider><Toaster position="bottom-right" /></body></html>;
}
