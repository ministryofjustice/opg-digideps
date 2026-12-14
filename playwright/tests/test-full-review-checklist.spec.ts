import { test } from "@playwright/test";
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
import PageErrorMessage from "./pageComponents/PageErrorMessage";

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

  const login = new AdminLoginPage(page);
  await login.loginAdmin(lodgingAdmin);

  const checklist = new AdminChecklistPage(page, report.id);
  await checklist.goto();
  await checklist.markOPG103SectionsSatisfactory();
  await checklist.referForStaffReview();
  await checklist.submitChecklistAndContinue();

  const submittedPage = new AdminChecklistSubmittedPage(page, report.id);
  await submittedPage.isExpected();

  await new AdminLogoutPage(page).goto();

  await login.loginAdmin(reviewAdmin);

  await checklist.goto();
  await checklist.expectFullReviewChecklist();
  await checklist.markFullReviewSectionsSatisfactory();
  await checklist.submitFullReviewChecklistAndContinue();

  const errors = new PageErrorMessage(page);
  await errors.expectErrorMessageLinks([
    "Please choose an option",
    "Please enter a reason for the final decision",
  ]);

  await checklist.chooseFinalDecision("No further action required");
  await checklist.submitFullReviewChecklistAndContinue();

  await errors.expectErrorMessageLinks([
    "Please enter a reason for the final decision",
  ]);

  await checklist.enterFinalDecisionReason(
    "The report has been reviewed and no further action is required.",
  );
  await checklist.submitFullReviewChecklistAndContinue();

  await submittedPage.isExpected();
});
