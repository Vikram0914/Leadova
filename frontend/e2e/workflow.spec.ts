import { expect, test, type Page } from "@playwright/test";

const admin = { email: "admin@leadova.test", password: "TestAdminPassword123!" };
const staffPassword = "TestStaffPassword123!";

async function signIn(page: Page, email: string, password: string) {
  await page.goto("/login");
  await page.getByLabel("Work email").fill(email);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByRole("button", { name: "Sign in" }).click();
  await expect(page).toHaveURL(/\/dashboard$/, { timeout: 20_000 });
}

test("admin creates staff; staff creates a business and follow-up; both see persisted records", async ({ browser, page }, testInfo) => {
  test.setTimeout(120_000);
  const suffix = testInfo.project.name;
  const staffEmail = `staff-${suffix}@leadova.test`;
  const businessName = `E2E Cedar Studio ${suffix}`;
  const followUpTitle = `Call Cedar Studio ${suffix} about their website`;
  await signIn(page, admin.email, admin.password);

  await page.goto("/team");
  await expect(page.getByRole("heading", { name: "Team management" })).toBeVisible();
  await page.getByRole("button", { name: "Add staff" }).click();
  const dialog = page.getByRole("dialog", { name: "Add staff member" });
  await dialog.getByLabel("Full name").fill("Test Staff");
  await dialog.getByLabel("Work email").fill(staffEmail);
  await dialog.getByLabel("Mobile number").fill("9876543210");
  await dialog.getByLabel("Password", { exact: true }).fill(staffPassword);
  await dialog.getByLabel("Confirm password").fill(staffPassword);
  await dialog.getByRole("button", { name: "Add staff" }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText(staffEmail)).toBeVisible();

  const staffContext = await browser.newContext();
  try {
    const staffPage = await staffContext.newPage();
    await signIn(staffPage, staffEmail, staffPassword);
    await staffPage.goto("/businesses");
    await staffPage.getByRole("button", { name: "Add business" }).click();
    const businessForm = staffPage.locator("form").filter({ has: staffPage.getByRole("heading", { name: "Add a business" }) });
    await businessForm.getByLabel("name").fill(businessName);
    await businessForm.getByLabel("industry").fill("Design services");
    await businessForm.getByLabel("area").fill("Adyar");
    await businessForm.getByRole("button", { name: "Save business" }).click();
    await expect(businessForm).toBeHidden();
    await staffPage.getByRole("button", { name: /All businesses/ }).click();
    await expect(staffPage.getByText(businessName).first()).toBeVisible();
    await staffPage.reload();
    await staffPage.getByRole("button", { name: /All businesses/ }).click();
    await expect(staffPage.getByText(businessName).first()).toBeVisible();

    await staffPage.goto("/follow-ups");
    await staffPage.getByRole("button", { name: "New follow-up" }).click();
    const followUpDialog = staffPage.getByRole("dialog", { name: "Schedule a follow-up" });
    await followUpDialog.getByLabel("Search business").fill(businessName);
    await followUpDialog.getByRole("combobox").selectOption({ label: businessName });
    await followUpDialog.getByLabel("Title").fill(followUpTitle);
    const due = new Date(Date.now() + 86_400_000).toISOString().slice(0, 16);
    await followUpDialog.getByLabel("Due date and time").fill(due);
    await followUpDialog.getByLabel("Notes").fill("Confirm the best time to call.");
    await followUpDialog.getByRole("button", { name: "Save follow-up" }).click();
    await expect(followUpDialog).toBeHidden();
    await expect(staffPage.getByText(followUpTitle).first()).toBeVisible();
    await staffPage.reload();
    await expect(staffPage.getByText(followUpTitle).first()).toBeVisible();

    await page.goto("/businesses");
    await page.getByRole("button", { name: /All businesses/ }).click();
    await expect(page.getByText(businessName).first()).toBeVisible();
    await page.reload();
    await page.getByRole("button", { name: /All businesses/ }).click();
    await expect(page.getByText(businessName).first()).toBeVisible();
    await page.goto("/follow-ups");
    await expect(page.getByText(followUpTitle).first()).toBeVisible();
    await page.reload();
    await expect(page.getByText(followUpTitle).first()).toBeVisible();
  } finally {
    await staffContext.close().catch(() => {});
  }
});
