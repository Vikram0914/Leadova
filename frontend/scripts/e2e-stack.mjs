import { spawn, spawnSync } from "node:child_process";
import { randomBytes } from "node:crypto";
import { existsSync, mkdirSync, writeFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const frontend = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const backend = resolve(frontend, "../backend");
if (existsSync(join(backend, "bootstrap/cache/config.php"))) {
  throw new Error("Remove Laravel's local config cache before running browser tests. The test stack will not use cached database settings.");
}
const container = `leadova-e2e-${randomBytes(5).toString("hex")}`;
const database = "leadova_e2e";
const databasePassword = "leadova_e2e_local_only";

const apiOrigin = "http://127.0.0.1:8100";
const appOrigin = "http://127.0.0.1:3100";
const backendEnv = {
  ...process.env,
  APP_ENV: "testing",
  APP_DEBUG: "false",
  APP_KEY: `base64:${randomBytes(32).toString("base64")}`,
  APP_URL: apiOrigin,
  FRONTEND_URL: appOrigin,
  SANCTUM_STATEFUL_DOMAINS: "127.0.0.1:3100",
  DB_CONNECTION: "mysql",
  DB_HOST: "127.0.0.1",
  DB_PORT: "3317",
  DB_DATABASE: database,
  DB_USERNAME: "leadova_e2e",
  DB_PASSWORD: databasePassword,
  DB_URL: "",
  SESSION_DRIVER: "database",
  SESSION_COOKIE: "leadova_e2e_session",
  SESSION_DOMAIN: "",
  CACHE_STORE: "array",
  QUEUE_CONNECTION: "database",
  MAIL_MAILER: "array",
  GEOAPIFY_API_KEY: "leadova_e2e_dummy_key",
  LEADOVA_TEST_GEOAPIFY_BASE_URL: "http://127.0.0.1:8101",
  PAGESPEED_API_KEY: "",
  GEMINI_API_KEY: "",
  POSTMARK_API_KEY: "",
  RESEND_API_KEY: "",
  SLACK_BOT_USER_OAUTH_TOKEN: "",
  AWS_ACCESS_KEY_ID: "",
  AWS_SECRET_ACCESS_KEY: "",
  E2E_ADMIN_EMAIL: "admin@leadova.test",
  E2E_ADMIN_PASSWORD: "TestAdminPassword123!",
};

function artisan(...args) {
  const result = spawnSync("php", ["artisan", ...args], {
    cwd: backend,
    env: backendEnv,
    encoding: "utf8",
    timeout: 120_000,
  });
  if (result.status !== 0) {
    process.stderr.write(result.stdout || "");
    process.stderr.write(result.stderr || "");
    throw new Error(`Laravel setup failed: artisan ${args[0]}`);
  }
}

const children = [];
let closing = false;
let mysqlStarted = false;
function shutdown(code = 0) {
  if (closing) return;
  closing = true;
  for (const child of children) child.kill();
  if (mysqlStarted) spawnSync("docker", ["stop", container], { stdio: "ignore", timeout: 20_000 });
  process.exit(code);
}

try {
  const mysql = spawnSync("docker", [
    "run", "--rm", "-d", "--name", container, "--label", "leadova.e2e=1",
    "-e", `MYSQL_ROOT_PASSWORD=${databasePassword}`,
    "-e", `MYSQL_DATABASE=${database}`,
    "-e", "MYSQL_USER=leadova_e2e",
    "-e", `MYSQL_PASSWORD=${databasePassword}`,
    "-p", "127.0.0.1:3317:3306", "mysql:8.4",
  ], { encoding: "utf8", timeout: 120_000 });
  if (mysql.status !== 0) throw new Error(`Could not start isolated MySQL container: ${mysql.stderr}`);
  mysqlStarted = true;
  let ready = false;
  for (let attempt = 0; attempt < 60; attempt++) {
    const check = spawnSync("docker", ["exec", container, "mysql", "-uleadova_e2e", `-p${databasePassword}`, database, "-e", "SELECT 1"], { stdio: "ignore", timeout: 5_000 });
    if (check.status === 0) { ready = true; break; }
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 1_000);
  }
  if (!ready) throw new Error("Isolated MySQL container did not become ready.");
  artisan("migrate", "--force", "--no-interaction");
  artisan("tinker", "--execute", [
    '$workspace = \\App\\Models\\Workspace::create(["name" => "Leadova browser test", "timezone" => "Asia/Kolkata", "monthly_budget" => 100]);',
    '\\Illuminate\\Support\\Facades\\DB::table("workspaces")->where("id", $workspace->id)->update(["monthly_budget" => 100]);',
    '$admin = \\App\\Models\\User::create(["workspace_id" => $workspace->id, "name" => "Test Admin", "email" => getenv("E2E_ADMIN_EMAIL"), "password_hash" => \\Illuminate\\Support\\Facades\\Hash::make(getenv("E2E_ADMIN_PASSWORD")), "role" => "admin", "status" => "active", "joined_at" => now()->toDateString()]);',
    '$integration = \\Illuminate\\Support\\Facades\\DB::table("integration_accounts")->insertGetId(["workspace_id" => $workspace->id, "provider_key" => "geoapify", "name" => "Geoapify Places", "purpose" => "E2E fixture", "status" => "connected", "unit_cost" => 0.01, "created_at" => now("UTC"), "updated_at" => now("UTC")]);',
    '\\Illuminate\\Support\\Facades\\DB::table("provider_limits")->insert(["workspace_id" => $workspace->id, "integration_id" => $integration, "monthly_request_cap" => 100, "monthly_credit_cap" => 1000, "pause_when_exceeded" => true]);',
    '\\Illuminate\\Support\\Facades\\DB::table("source_storage_approvals")->insert(["workspace_id" => $workspace->id, "provider_key" => "geoapify", "source_host" => "www.openstreetmap.org", "license_reference" => "OpenStreetMap ODbL 1.0; Geoapify Places", "terms_url" => "https://www.geoapify.com/terms-and-conditions/", "allowed_fields" => json_encode(["name", "industry", "area", "city", "state", "country", "pin", "phone", "website"]), "retention_days" => 365, "review_note" => "E2E fixture only", "approved_by" => $admin->id, "approved_at" => now("UTC"), "expires_at" => now("UTC")->addMonth()]);',
  ].join(" "));
  mkdirSync(join(frontend, "test-results"), { recursive: true });
  writeFileSync(join(frontend, "test-results/e2e-runtime.json"), JSON.stringify({ backendEnv }));
  const provider = spawn(process.execPath, [join(frontend, "scripts/e2e-geoapify.mjs")], { cwd: frontend, stdio: "inherit" });
  children.push(provider);
  const api = spawn("php", ["-S", "127.0.0.1:8100", "-t", "public", "public/index.php"], { cwd: backend, env: backendEnv, stdio: "inherit" });
  children.push(api);
  const web = spawn(process.execPath, [join(frontend, "node_modules/next/dist/bin/next"), "dev", "--hostname", "127.0.0.1", "--port", "3100"], {
    cwd: frontend,
    env: { ...process.env, NEXT_PUBLIC_API_ORIGIN: apiOrigin },
    stdio: "inherit",
  });
  children.push(web);
  for (const child of children) child.on("exit", (code) => shutdown(code || 1));
  process.on("SIGINT", () => shutdown());
  process.on("SIGTERM", () => shutdown());
} catch (error) {
  process.stderr.write(`${error instanceof Error ? error.message : error}\n`);
  shutdown(1);
}
