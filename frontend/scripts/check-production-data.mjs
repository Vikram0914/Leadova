import fs from "node:fs";
import path from "node:path";

const root = path.resolve("src");
const patterns = [/@\/mock-data/, /demoToday/, /seeded(?:Activities|FollowUps|Schedules|Runs)/, /persist\s*\(/, /simulated discovery/i, /fake provider/i];
const files = [];
function visit(directory) {
  for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
    const file = path.join(directory, entry.name);
    if (entry.isDirectory()) visit(file);
    else if (/\.(tsx?|jsx?)$/.test(entry.name) && !entry.name.endsWith(".generated.ts")) files.push(file);
  }
}
visit(root);
const matches = files.flatMap((file) => {
  const content = fs.readFileSync(file, "utf8");
  return patterns.filter((pattern) => pattern.test(content)).map((pattern) => `${path.relative(root, file)}: ${pattern}`);
});
if (matches.length) { console.error(matches.join("\n")); process.exitCode = 1; }
else console.log(`Production data check passed (${files.length} source files).`);
