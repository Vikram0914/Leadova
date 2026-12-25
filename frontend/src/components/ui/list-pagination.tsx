"use client";

type ListPaginationProps = { total: number; page: number; pageSize: number; onPageChange: (page: number) => void; onPageSizeChange: (size: number) => void; label: string };
export function ListPagination({ total, page, pageSize, onPageChange, onPageSizeChange, label }: ListPaginationProps) {
  const pages = Math.max(1, Math.ceil(total / pageSize));
  const current = Math.min(page, pages - 1);
  const start = total ? current * pageSize + 1 : 0;
  const end = Math.min(total, (current + 1) * pageSize);
  return <nav className="list-pagination" aria-label={`${label} pagination`}><div className="list-pagination-range">Showing <strong>{start}–{end}</strong> of <strong>{total}</strong> {label}</div><div className="list-pagination-controls"><label>Rows per page <select value={pageSize} onChange={(event) => onPageSizeChange(Number(event.target.value))} aria-label={`${label} per page`}><option value={5}>5</option><option value={10}>10</option><option value={20}>20</option></select></label><button type="button" disabled={current === 0} onClick={() => onPageChange(current - 1)}>Previous</button><span className="list-pagination-pages">{Array.from({ length: pages }, (_, index) => <button type="button" key={index} aria-label={`Page ${index + 1}`} aria-current={index === current ? "page" : undefined} onClick={() => onPageChange(index)}>{index + 1}</button>)}</span><button type="button" disabled={current >= pages - 1} onClick={() => onPageChange(current + 1)}>Next</button></div></nav>;
}
