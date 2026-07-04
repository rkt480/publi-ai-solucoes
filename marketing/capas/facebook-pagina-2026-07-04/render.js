const path = require("path");
const { chromium } = require("/Users/raphael/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright");

const chromePath = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome";

(async () => {
  const browser = await chromium.launch({
    headless: true,
    executablePath: chromePath,
  });

  const page = await browser.newPage({
    viewport: { width: 820, height: 360 },
    deviceScaleFactor: 1,
  });

  const htmlPath = path.resolve(__dirname, "index.html");
  await page.goto(`file://${htmlPath}`, { waitUntil: "networkidle" });

  const cover = page.locator(".canvas");
  const filename = await cover.getAttribute("data-export");

  await cover.screenshot({
    path: path.resolve(__dirname, filename),
  });

  await browser.close();
})();
