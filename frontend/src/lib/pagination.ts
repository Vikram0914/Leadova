export type PageItem = number | "ellipsis";

export function paginationItems(page: number, lastPage: number): PageItem[] {
  if (lastPage < 1) return [];

  const visible = new Set<number>();
  for (let number = 1; number <= Math.min(3, lastPage); number++) visible.add(number);
  for (let number = Math.max(1, page - 1); number <= Math.min(lastPage, page + 1); number++) visible.add(number);
  for (let number = Math.max(1, lastPage - 1); number <= lastPage; number++) visible.add(number);

  const sorted = [...visible].sort((a, b) => a - b);
  const items: PageItem[] = [];
  for (const number of sorted) {
    const previous = items.at(-1);
    if (typeof previous === "number" && number - previous === 2) items.push(previous + 1);
    else if (typeof previous === "number" && number - previous > 2) items.push("ellipsis");
    items.push(number);
  }
  return items;
}
