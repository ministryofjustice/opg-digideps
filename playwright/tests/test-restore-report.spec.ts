import { test } from "@playwright/test";
import {
  createFixtureViaApi,
  getAdminUserFixture,
  Scenario,
  setupFixture,
} from "./fixtures/fixtures";
import AdminLoginPage from "./pages/AdminLoginPage";
import AdminClientDetailsPage from "./pages/AdminClientDetailsPage";
import AdminRestoreReportPage from "./pages/AdminRestoreReportPage";
import PageOpgBanner from "./pageComponents/PageOpgBanner";

const inactiveStartDate = "2024-07-01";
const activeStartDate = "2025-07-01";

function orderFixture(reportType: string, active: boolean, startDate: string) {
  return {
    reportType: reportType.replace(/-4$/, ""),
    active,
    single: !reportType.endsWith("-4"),
    reports: [{ startDate: new Date(startDate) }],
  };
}

for (const { fromReportType, toReportType, reportTypeLabel } of [
  {
    fromReportType: "OPG102",
    toReportType: "OPG103",
    reportTypeLabel: "Personal and Financial Affairs",
  },
  {
    fromReportType: "OPG103",
    toReportType: "OPG102",
    reportTypeLabel: "Personal and Financial Affairs",
  },
  {
    fromReportType: "OPG102",
    toReportType: "OPG102-4",
    reportTypeLabel: "Personal and Financial Affairs",
  },
  {
    fromReportType: "OPG102-4",
    toReportType: "OPG102",
    reportTypeLabel: "Personal and Financial Affairs with Health and Welfare",
  },
  {
    fromReportType: "OPG102-4",
    toReportType: "OPG102-4",
    reportTypeLabel: "Personal and Financial Affairs with Health and Welfare",
  },
  {
    fromReportType: "OPG103",
    toReportType: "OPG103-4",
    reportTypeLabel: "Personal and Financial Affairs",
  },
  {
    fromReportType: "OPG103-4",
    toReportType: "OPG103",
    reportTypeLabel: "Personal and Financial Affairs with Health and Welfare",
  },
  {
    fromReportType: "OPG103-4",
    toReportType: "OPG103-4",
    reportTypeLabel: "Personal and Financial Affairs with Health and Welfare",
  },
  {
    fromReportType: "OPG104",
    toReportType: "OPG104",
    reportTypeLabel: "Health and Welfare",
  },
]) {
  test(`an ${fromReportType} report on a closed court order can be restored over an ${toReportType} report on the active court order`, async ({
    page,
  }) => {
    const fixture = await setupFixture(
      createFixtureViaApi("/fixtures/scenarios/generic", [
        orderFixture(fromReportType, false, inactiveStartDate),
        orderFixture(toReportType, true, activeStartDate),
      ]),
    );
    const scenario = fixture.data as Scenario;
    const clientId = scenario.client.id;

    // A hybrid report appears under both of its court orders in the fixture.
    const reports = scenario.orders.flatMap(({ reports }) => reports);
    const activeReport = reports.find(
      ({ startDate }) => startDate === activeStartDate,
    );
    const inactiveReport = reports.find(
      ({ startDate }) => startDate === inactiveStartDate,
    );
    if (!activeReport || !inactiveReport) {
      throw new Error("Fixture did not create both reports");
    }
    const courtOrderReferences = scenario.orders
      .filter(({ reports }) =>
        reports.some(({ id }) => id === inactiveReport.id),
      )
      .map(({ courtOrderUid }) => courtOrderUid)
      .join(", ");

    const adminLoginPage = new AdminLoginPage(page);
    await adminLoginPage.loginAdmin(getAdminUserFixture());

    const adminClientDetailsPage = new AdminClientDetailsPage(page, clientId);
    await adminClientDetailsPage.goto();
    const clientName = await page
      .getByRole("heading", { level: 1 })
      .filter({ hasText: scenario.client.lastName })
      .innerText();

    await adminClientDetailsPage.expectReport(
      "active",
      "2025-2026",
      toReportType,
    );
    await adminClientDetailsPage.expectReport(
      "unsubmitted (closed court orders)",
      "2024-2025",
      fromReportType,
    );

    await adminClientDetailsPage.restoreReport("2024-2025");

    const adminRestoreReportPage = new AdminRestoreReportPage(
      page,
      activeReport.id,
      inactiveReport.id,
      clientId,
    );
    await adminRestoreReportPage.isExpected();
    await adminRestoreReportPage.expectConfirmation({
      courtOrderReferences,
      clientName,
      reportType: reportTypeLabel,
      period: "1 July 2024 to 30 June 2025",
    });
    await adminRestoreReportPage.confirmRestore();

    await new PageOpgBanner(page).expectSuccessMessage(
      "Report restore complete",
    );

    // Both reports keep their dates, and the restored report takes the active type.
    await adminClientDetailsPage.expectReport(
      "active",
      "2024-2025",
      toReportType,
    );
    await adminClientDetailsPage.expectReport(
      "unsubmitted (closed court orders)",
      "2025-2026",
      toReportType,
    );
  });
}
