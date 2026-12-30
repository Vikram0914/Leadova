import { expect, test, type Page } from "@playwright/test";

const admin = { email: "admin@leadova.test", password: "TestAdminPassword123!" };
const staff = { email: "role-staff@leadova.test", password: "TestStaffPassword123!" };

async function signIn(page: Page, email: string, password: string) {
  await page.goto("/login");
  await page.getByLabel("Work email").fill(email);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByRole("button", { name: "Sign in" }).click();
  await expect(page).toHaveURL(/\/dashboard$/, { timeout: 20_000 });
}

test("staff cannot open or call admin settings", async ({ browser, page }, testInfo) => {
  test.setTimeout(120_000);
  const suffix = testInfo.project.name;
  const staffEmail = `role-staff-${suffix}@leadova.test`;
  await signIn(page, admin.email, admin.password);
  await page.goto("/team");
  await page.getByRole("button", { name: "Add staff" }).click();
  const dialog = page.getByRole("dialog", { name: "Add staff member" });
  await dialog.getByLabel("Full name").fill("Role Test Staff");
  await dialog.getByLabel("Work email").fill(staffEmail);
  await dialog.getByLabel("Mobile number").fill("9876543210");
  await dialog.getByLabel("Password", { exact: true }).fill(staff.password);
  await dialog.getByLabel("Confirm password").fill(staff.password);
  await dialog.getByRole("button", { name: "Add staff" }).click();
  await expect(dialog).toBeHidden();

  const staffContext = await browser.newContext();
  try {
    const staffPage = await staffContext.newPage();
    await signIn(staffPage, staffEmail, staff.password);
    await expect(staffPage.getByRole("link", { name: "Settings" })).toHaveCount(0);
    await staffPage.goto("/settings");
    await expect(staffPage.getByRole("heading", { name: "This page requires admin access" })).toBeVisible();
    const response = await staffPage.evaluate(async () => {
      const result = await fetch("http://127.0.0.1:8100/api/v1/workspace", { credentials: "include", headers: { Accept: "application/json" } });
      return { status: result.status, body: await result.json() };
    });
    expect(response.status).toBe(403);
    expect(response.body.error.code).toBe("FORBIDDEN");
  } finally {
    await staffContext.close();
  }
});
