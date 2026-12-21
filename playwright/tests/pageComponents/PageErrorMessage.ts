// checks text in the page-level error message box
import { expect, Page } from "@playwright/test";

export default class PageErrorMessage {
  private selector: string = "div.govuk-error-summary";

  constructor(private page: Page) {}

  async expectErrorMessage(message: string) {
    const errorMessageElement = await this.page
      .locator(this.selector)
      .textContent();
    expect(errorMessageElement).toContain(message);
  }

  // checks that the error summary links exactly match the given messages
  async expectErrorMessageLinks(messages: string[]) {
    const links = this.page.locator(this.selector).getByRole("link");
    await expect(links).toHaveCount(messages.length);
    for (const message of messages) {
      await expect(
        links.filter({ hasText: message }),
        `error summary should contain "${message}"`,
      ).toHaveCount(1);
    }
  }
}
