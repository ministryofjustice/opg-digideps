import { type Page, test } from "@playwright/test";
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

function orderFixture(
  reportType: string,
  active: boolean,
  startDate: string,
  dual: boolean,
) {
  return {
    reportType: reportType.replace(/-4$/, ""),
    active,
    single: !reportType.endsWith("-4"),
    dual,
    reports: [{ startDate: new Date(startDate) }],
  };
}

async function openClientDetails(
  page: Page,
  fromReportType: string,
  toReportType: string,
  { fromDual = false, toDual = false } = {},
) {
  const fixture = await setupFixture(
    createFixtureViaApi("/fixtures/scenarios/generic", [
      orderFixture(fromReportType, false, inactiveStartDate, fromDual),
      orderFixture(toReportType, true, activeStartDate, toDual),
    ]),
  );
  const scenario = fixture.data as Scenario;
  const adminLoginPage = new AdminLoginPage(page);
  await adminLoginPage.loginAdmin(getAdminUserFixture());

  const adminClientDetailsPage = new AdminClientDetailsPage(
    page,
    scenario.client.id,
  );
  await adminClientDetailsPage.goto();

  return { scenario, adminClientDetailsPage };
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
    const { scenario, adminClientDetailsPage } = await openClientDetails(
      page,
      fromReportType,
      toReportType,
    );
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

for (const [fromReportType, toReportType] of [
  ["OPG102", "OPG104"],
  ["OPG104", "OPG102"],
  ["OPG103", "OPG104"],
  ["OPG104", "OPG103"],
]) {
  test(`the Restore link is not shown for a closed ${fromReportType} report with an active ${toReportType} report`, async ({
    page,
  }) => {
    const { adminClientDetailsPage } = await openClientDetails(
      page,
      fromReportType,
      toReportType,
    );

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

    await adminClientDetailsPage.expectNoRestoreReportLink();
  });
}

for (const { activeDual, restorableTypes, description } of [
  {
    activeDual: true,
    restorableTypes: ["102", "104"],
    description:
      "PFA and HW reports on closed dual court orders each have a Restore link for the matching active dual report",
  },
  {
    activeDual: false,
    restorableTypes: ["102"],
    description:
      "only the PFA report on closed dual court orders has a Restore link when the active court order is PFA only",
  },
]) {
  test(description, async ({ page }) => {
    const { scenario, adminClientDetailsPage } = await openClientDetails(
      page,
      "OPG102",
      "OPG102",
      { fromDual: true, toDual: activeDual },
    );

    const reports = scenario.orders.flatMap(({ reports }) => reports);
    const findReportId = (startDate: string, type: string) => {
      const report = reports.find(
        (report) => report.startDate === startDate && report.type === type,
      );
      if (!report) {
        throw new Error(
          `Fixture did not create a ${type} report from ${startDate}`,
        );
      }
      return report.id;
    };

    for (const type of restorableTypes) {
      await adminClientDetailsPage.expectReport(
        "active",
        "2025-2026",
        `OPG${type}`,
      );
    }
    for (const reportType of ["OPG102", "OPG104"]) {
      await adminClientDetailsPage.expectReport(
        "unsubmitted (closed court orders)",
        "2024-2025",
        reportType,
      );
    }

    await adminClientDetailsPage.expectRestoreReportLinks(
      restorableTypes.map((type) => ({
        replaceableReportId: findReportId(activeStartDate, type),
        restoreFromReportId: findReportId(inactiveStartDate, type),
      })),
    );
  });
}
