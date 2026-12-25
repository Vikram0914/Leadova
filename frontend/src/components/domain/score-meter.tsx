export function ScoreMeter({ score }: { score: number }) {
  return <div className="flex items-center gap-2" aria-label={`Opportunity score ${score} out of 100`}><div className="h-1.5 w-16 overflow-hidden rounded-full bg-[#dce8e8]"><div className="h-full rounded-full bg-[#167d8d]" style={{ width: `${score}%` }} /></div><span className="font-semibold tabular-nums">{score}</span></div>;
}
