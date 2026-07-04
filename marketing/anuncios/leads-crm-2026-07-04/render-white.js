const path = require("path");
const { chromium } = require("/Users/raphael/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright");

const chromePath = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome";

(async () => {
  const browser = await chromium.launch({
    headless: true,
    executablePath: chromePath,
  });

  const page = await browser.newPage({
    viewport: { width: 1200, height: 2100 },
    deviceScaleFactor: 1,
  });

  const htmlPath = path.resolve(__dirname, "index-white.html");
  await page.goto(`file://${htmlPath}`, { waitUntil: "networkidle" });

  const ads = await page.locator(".ad").all();

  for (const ad of ads) {
    const filename = await ad.getAttribute("data-export");
    await ad.screenshot({
      path: path.resolve(__dirname, filename),
    });
  }

  await browser.close();
})();
