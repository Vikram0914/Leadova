import { execFileSync } from "node:child_process";
import { rmSync } from "node:fs";
import { resolve } from "node:path";

export default function teardown() {
  try {
    const ids = execFileSync("docker", ["ps", "-q", "--filter", "label=leadova.e2e=1"], { encoding: "utf8" }).trim().split(/\s+/).filter(Boolean);
    for (const id of ids) execFileSync("docker", ["stop", id], { stdio: "ignore" });
  } catch {
    // The stack may have failed before Docker started.
  }
  rmSync(resolve(__dirname, "../test-results/e2e-runtime.json"), { force: true });
}
