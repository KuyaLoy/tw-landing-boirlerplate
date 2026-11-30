// The deploy's promises, checked: FTPS is the default, plain FTP is refused, and a .env is never uploaded or
// removed (it is put on the server by hand once). Run: npm test (Node 20+; the stage test runs the real build).
import { test } from "node:test";
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const workflow = fs.readFileSync(path.join(root, ".github/workflows/deploy.yml"), "utf8");

test("FTPS (FTP over TLS) is the default protocol", () => {
  assert.match(workflow, /DEPLOY_PROTOCOL: \$\{\{ vars\.DEPLOY_PROTOCOL \|\| 'ftps' \}\}/);
  assert.match(workflow, /set ftp:ssl-force true/);
  assert.match(workflow, /set ftp:ssl-protect-data true/);
  assert.match(workflow, /set ssl:verify-certificate true/);
});

test("only ftps and sftp are accepted: plain FTP is refused", () => {
  const block = workflow.slice(workflow.indexOf('case "$DEPLOY_PROTOCOL" in'), workflow.indexOf("esac", workflow.indexOf('case "$DEPLOY_PROTOCOL" in')));
  assert.deepEqual([...block.matchAll(/^\s+(\w+|\*)\)/gm)].map((m) => m[1]), ["sftp", "ftps", "*"]);
  assert.match(block, /\*\)\s+echo "::error::DEPLOY_PROTOCOL must be ftps or sftp/);
});

test("DEPLOY_PATH may be the FTP account's own folder (.), never / or a path with ..", () => {
  assert.match(workflow, /case "\$DEPLOY_PATH" in \/\|""\|\*\.\.\*\)/);
});

test("the env guard drops every .env from the upload and removal lists, keeps .env.example", (t) => {
  const bash = spawnSync("bash", ["-c", "echo ok"], { encoding: "utf8" });
  if (bash.status !== 0) return t.skip("bash not found");
  const start = workflow.indexOf("# >>> env-guard");
  const end = workflow.indexOf("# <<< env-guard");
  assert.ok(start > 0 && end > start, "env-guard block missing from deploy.yml");
  const guard = workflow.slice(start, end).replace(/^ {10}/gm, "");
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "deploy-guard-"));
  try {
    fs.writeFileSync(path.join(dir, "upload.list"), ["index.php", ".env", ".env.example", "sub/.env.local", "a.env.php", ""].join("\n"));
    fs.writeFileSync(path.join(dir, "delete.list"), [".env", ".env.production", "old.php", ""].join("\n"));
    const run = spawnSync("bash", ["-c", `set -euo pipefail\n${guard}`], { env: { ...process.env, T: dir }, encoding: "utf8" });
    assert.equal(run.status, 0, run.stderr);
    const read = (f) => fs.readFileSync(path.join(dir, f), "utf8").split("\n").filter(Boolean).sort();
    assert.deepEqual(read("upload.list"), [".env.example", "a.env.php", "index.php"]);
    assert.deepEqual(read("delete.list"), ["old.php"]);
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
});

test("the staged upload holds no .env (a local .env and .env.local present), but .env.example", () => {
  const made = [];
  for (const name of [".env", ".env.local"]) {
    const file = path.join(root, name);
    if (!fs.existsSync(file)) {
      fs.writeFileSync(file, "SMTP_PASS=test-only\n");
      made.push(file);
    }
  }
  const stage = path.join(root, "build", "test-stage");
  try {
    const run = spawnSync(process.execPath, ["build.js", "--prod", "--stage", "build/test-stage"], { cwd: root, encoding: "utf8" });
    assert.equal(run.status, 0, run.stdout + run.stderr);
    const files = [];
    (function walk(dir) {
      for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) walk(full);
        else files.push(path.relative(stage, full).split(path.sep).join("/"));
      }
    })(stage);
    assert.deepEqual(files.filter((f) => /(^|\/)\.env(\.|$)/.test(f)), [".env.example"]);
    assert.deepEqual(files.filter((f) => /^(tests|\.github|node_modules|storage)\//.test(f) || f.endsWith(".md")), []);
    for (const need of ["index.php", ".htaccess", "config/config.php", "partials/form.php"]) assert.ok(files.includes(need), need);
  } finally {
    fs.rmSync(stage, { recursive: true, force: true });
    for (const file of made) fs.rmSync(file, { force: true });
  }
});
