import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { expect, test, type Page } from "@playwright/test";

const backend = resolve(__dirname, "../../backend");
const api = "http://127.0.0.1:8100/api/v1";

async function readRun(page: Page, id: string) {
  return page.evaluate(async ({ api, id }) => {
    const response = await fetch(`${api}/discovery/runs/${id}`, { credentials: "include", headers: { Accept: "application/json" } });
    return { status: response.status, body: await response.json() };
  }, { api, id });
}

async function signIn(page: Page) {
  await page.goto("/login");
  await page.getByLabel("Work email").fill("admin@leadova.test");
  await page.getByLabel("Password", { exact: true }).fill("TestAdminPassword123!");
  await page.getByRole("button", { name: "Sign in" }).click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

function workQueue() {
  const { backendEnv } = JSON.parse(readFileSync(resolve(__dirname, "../test-results/e2e-runtime.json"), "utf8"));
  execFileSync("php", ["artisan", "queue:work", "database", "--queue=default,audits", "--stop-when-empty", "--tries=1", "--no-interaction"], {
    cwd: backend, env: backendEnv, encoding: "utf8", timeout: 60_000,
  });
}

test("discovery moves from queued to complete and failed using only local provider fixtures", async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== "chromium", "The queue lifecycle runs once against the shared isolated database.");
  test.setTimeout(120_000);
  await signIn(page);

  for (const [category, outcome] of [["Bakery", "complete"], ["Restaurant", "failed"]] as const) {
    await page.goto("/discovery");
    await page.getByLabel("Search name").fill(`E2E ${category} fixture`);
    await page.getByLabel("Business category").selectOption(category);
    await page.getByRole("button", { name: "Run discovery" }).click();
    await expect(page).toHaveURL(/\/discovery\/history\?run=/);
    const runId = new URL(page.url()).searchParams.get("run");
    expect(runId).toBeTruthy();
    const queued = await readRun(page, runId!);
    expect(queued.status).toBe(200);
    expect(queued.body.data.status).toBe("queued");

    workQueue();
    const finished = await readRun(page, runId!);
    expect(finished.status).toBe(200);
    const run = finished.body.data;
    expect(run.status, JSON.stringify(run)).toBe(outcome);
    if (outcome === "failed") expect(run.error_code).toBe("PROVIDER_AUTH");
    await page.reload();
    await expect(page.getByRole("heading", { name: `E2E ${category} fixture` })).toBeVisible();
  }
});
