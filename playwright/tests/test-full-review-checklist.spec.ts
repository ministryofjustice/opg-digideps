import { expect, test } from "@playwright/test";
import {
  createFixtureViaApi,
  getUserFixture,
  Scenario,
  setupFixture,
} from "./fixtures/fixtures";
import AdminChecklistPage from "./pages/AdminChecklistPage";
import AdminChecklistSubmittedPage from "./pages/AdminChecklistSubmittedPage";
import AdminLoginPage from "./pages/AdminLoginPage";
import AdminLogoutPage from "./pages/AdminLogoutPage";

test("full review requires a final decision and reason before submission", async ({
  page,
}) => {
  const [fixture, lodgingAdmin, reviewAdmin] = await Promise.all([
    setupFixture(
      createFixtureViaApi("/fixtures/scenarios/laysimple", {
        deputyReference: "test-full-review-checklist-user",
      }),
    ),
    getUserFixture("Admin", "PRO"),
    getUserFixture("Admin", "PRO"),
  ]);
  const scenario = fixture.data as Scenario;
  const report = scenario.orders[0].reports.find((item) => item.submitted);
  if (!report) {
    throw new Error("Fixture did not create a submitted report");
  }

  const checklist = new AdminChecklistPage(page, report.id);
  const submittedPage = new AdminChecklistSubmittedPage(page, report.id);
  const login = new AdminLoginPage(page);
  await login.loginAdmin(lodgingAdmin);
  await checklist.goto();
  await checklist.markOPG103SectionsSatisfactory();
  await page
    .getByRole("radio", { name: "I am referring the case for a staff review" })
    .check();
  await checklist.submitChecklistAndContinue();
  await submittedPage.isExpected();

  await new AdminLogoutPage(page).goto();
  await login.loginAdmin(reviewAdmin);
  await checklist.goto();

  const review = page.locator(".behat-region-full-review-checklist");
  await expect(review).toBeVisible();
  for (const question of [
    "R1.1",
    "R2.1",
    "R3.1",
    "R3.2",
    "R3.3",
    "R3.4",
    "R3.5",
    "R4.1",
  ]) {
    await review
      .getByRole("group", { name: question })
      .getByLabel("Yes")
      .check();
  }

  const submit = review.getByRole("button", {
    name: "Submit checklist and continue",
  });
  const summary = review.locator("#error-summary");
  await submit.click();
  await expect(
    summary.getByRole("link", { name: "Please choose an option" }),
  ).toBeVisible();
  await expect(
    summary.getByRole("link", {
      name: "Please enter a reason for the final decision",
    }),
  ).toBeVisible();
  await expect(summary.getByRole("link")).toHaveCount(2);

  await review
    .getByRole("radio", { name: "No further action required" })
    .check();
  await submit.click();
  await expect(
    summary.getByRole("link", { name: "Please choose an option" }),
  ).toHaveCount(0);
  await expect(
    summary.getByRole("link", {
      name: "Please enter a reason for the final decision",
    }),
  ).toBeVisible();
  await expect(summary.getByRole("link")).toHaveCount(1);

  await review
    .getByRole("textbox", { name: "Reason for final decision" })
    .fill("The report has been reviewed and no further action is required.");
  await submit.click();
  await submittedPage.isExpected();
});
