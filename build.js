const fs = require("fs");
const path = require("path");
const postcss = require("postcss");
const tailwindcssPostcss = require("@tailwindcss/postcss");
const cssnano = require("cssnano");
const esbuild = require("esbuild");
const chokidar = require("chokidar");
const browserSync = require("browser-sync").create();
const net = require("net");
const archiver = require("archiver");

// ========== PATHS ==========
// source/ = editable source files (you edit these)
// min/    = compiled minified output (committed to git, served to the browser
//           in both local and production — works without running npm)
const srcDir = path.join(__dirname, "assets", "css", "source");
const cssMinDir = path.join(__dirname, "assets", "css", "min");
const jsSrcDir = path.join(__dirname, "assets", "js", "source");
const jsMinDir = path.join(__dirname, "assets", "js", "min");

// ========== CONFIG ==========
// JS files to compile (add more as needed)
const jsFiles = ["script.js", "attribution.js"];

// Tailwind on/off. Off = plain CSS: style.css keeps its @import of custom.css
// and the Tailwind-only lines (@import "tailwindcss/...", @source, @theme) are
// dropped, so a page written in custom CSS builds without converting it.
// Off for one build:  npm run build -- --no-tailwind   (or TAILWIND=off)
// Off for good:       set USE_TAILWIND = false here.
const USE_TAILWIND = true;
const useTailwind =
  USE_TAILWIND && !process.argv.includes("--no-tailwind") && process.env.TAILWIND !== "off";

// Main CSS file (Tailwind entry point)
const mainFile = "style.css";

// Files imported by style.css (buildMainCSS inlines these)
const importedFiles = ["custom.css"];

// Files compiled separately (with Tailwind for @apply support)
const separateWithTailwind = ["critical.css", "responsive.css", "reset.css"];

// Files compiled separately (plain CSS, no Tailwind)
const separatePlain = [];

// Files compiled for inline critical CSS (fonts — inlined in <style> tag, no @apply needed)
const inlineCriticalFiles = ["fonts.css"];

// Ensure output directories exist
[cssMinDir, jsMinDir].forEach((dir) => {
  if (!fs.existsSync(dir)) {
    fs.mkdirSync(dir, { recursive: true });
  }
});

// ========== ENVIRONMENT ==========
function isDevelopment() {
  if (process.env.NODE_ENV === "production") return false;
  if (process.env.NODE_ENV === "development") return true;
  if (process.argv.includes("--dev")) return true;
  if (process.argv.includes("--prod")) return false;
  if (process.argv.includes("--watch")) return true;
  return false;
}

const isDev = isDevelopment();

// Platform detection — controls watcher strategy.
// Native FS events (fsevents on Mac, inotify on Linux) are fast and accurate,
// no polling needed. Windows FS events are unreliable across SMB/network shares
// and editors that swap-write — polling is the safe path there.
const isWindows = process.platform === "win32";
const watchUsePolling = isWindows;
const watchInterval = isWindows ? 300 : 100;

// ========== CSS COMPILATION ==========

// Build main CSS by inlining @import statements
function buildMainCSS() {
  const stylePath = path.join(srcDir, mainFile);
  let mainContent = fs.readFileSync(stylePath, "utf8");

  // Replace @import "./file.css" with actual file contents
  importedFiles.forEach((importFile) => {
    const importPath = path.join(srcDir, importFile);
    if (fs.existsSync(importPath)) {
      const importContent = fs.readFileSync(importPath, "utf8");
      const importPattern = new RegExp(
        `@import\\s+["']\\./${importFile.replace(".", "\\.")}["'];?\\s*`,
        "g"
      );
      mainContent = mainContent.replace(
        importPattern,
        `\n/* ========== ${importFile.toUpperCase().replace(".CSS", "")} ========== */\n${importContent}\n`
      );
    }
  });

  if (!useTailwind) {
    mainContent = stripTailwind(mainContent);
  }
  return mainContent;
}

// Remove the Tailwind-only syntax so plain PostCSS + cssnano can build it.
function stripTailwind(css) {
  // Only at-rules at the start of a line: "@theme" inside a comment stays.
  const out = css
    .replace(/^\s*@import\s+["']tailwindcss[^"']*["'][^;]*;/gm, "")
    .replace(/^\s*@reference\s+[^;]+;/gm, "")
    .replace(/^\s*@source\s+[^;]+;/gm, "")
    .replace(/^\s*@theme[^{;]*\{[^}]*\}/gm, "");
  if (/^\s*@apply\b/m.test(out)) {
    console.warn("  ! @apply found with Tailwind off: those rules will not compile. Write plain CSS or turn Tailwind on.");
  }
  return out;
}

async function compileFile(file, isMain = false) {
  const sourcePath = path.join(srcDir, file);
  const cssMinPath = path.join(cssMinDir, file.replace(".css", ".min.css"));

  if (!fs.existsSync(sourcePath)) {
    return false;
  }

  try {
    let cssContent = isMain ? buildMainCSS() : fs.readFileSync(sourcePath, "utf8");
    if (!isMain && !useTailwind) cssContent = stripTailwind(cssContent);

    // Build PostCSS plugins
    const plugins = [];

    // Tailwind CSS 4 (handles nesting + autoprefixer internally)
    if (useTailwind && (isMain || separateWithTailwind.includes(file))) {
      plugins.push(tailwindcssPostcss());
    }

    // Always minify
    plugins.push(cssnano({ preset: "default" }));

    const result = await postcss(plugins).process(cssContent, {
      from: sourcePath,
      to: cssMinPath,
      map: isDev ? { inline: false } : false,
    });

    fs.writeFileSync(cssMinPath, result.css);

    if (result.map && isDev) {
      fs.writeFileSync(cssMinPath + ".map", result.map.toString());
    }

    const fileSize = (fs.statSync(cssMinPath).size / 1024).toFixed(2);
    console.log(`  ✓ ${file} → ${path.basename(cssMinPath)} (${fileSize} KB)`);
    return true;
  } catch (error) {
    console.error(`  ✗ Error compiling ${file}:`);
    console.error(`    ${error.message}`);
    if (error.stack) {
      error.stack.split("\n").slice(0, 3).forEach((line) => console.error(`    ${line}`));
    }
    return false;
  }
}

// ========== JAVASCRIPT COMPILATION ==========

async function compileJS(file) {
  const sourcePath = path.join(jsSrcDir, file);
  const outputPath = path.join(jsMinDir, file.replace(".js", ".min.js"));

  if (!fs.existsSync(sourcePath)) {
    console.error(`  ✗ JS file not found: ${file}`);
    return false;
  }

  try {
    await esbuild.build({
      entryPoints: [sourcePath],
      outfile: outputPath,
      bundle: false,
      minify: true,
      sourcemap: isDev,
      target: ["es2018"],
    });

    const fileSize = (fs.statSync(outputPath).size / 1024).toFixed(2);
    console.log(`  ✓ ${file} → ${path.basename(outputPath)} (${fileSize} KB)`);
    return true;
  } catch (error) {
    console.error(`  ✗ Error compiling ${file}: ${error.message}`);
    return false;
  }
}

// ========== BUILD ALL ==========

async function buildAll() {
  const mode = isDev ? "dev" : "prod";
  console.log(`\n── CSS (${mode}) ──`);

  // Build main file (Tailwind + imports)
  const mainResult = await compileFile(mainFile, true);

  // Build separate files with Tailwind (for @apply)
  const twResults = await Promise.all(
    separateWithTailwind.map(async (file) => ({ file, success: await compileFile(file) }))
  );

  // Build separate plain CSS files
  const plainResults = await Promise.all(
    separatePlain.map(async (file) => ({ file, success: await compileFile(file) }))
  );

  // Build inline critical CSS files (reset, fonts)
  const inlineResults = await Promise.all(
    inlineCriticalFiles.map(async (file) => ({ file, success: await compileFile(file) }))
  );

  const allCss = [{ file: mainFile, success: mainResult }, ...twResults, ...plainResults, ...inlineResults];

  console.log(`\n── JS (${mode}) ──`);
  const jsResults = await Promise.all(
    jsFiles.map(async (file) => ({ file, success: await compileJS(file) }))
  );

  const successCount = allCss.filter((r) => r.success).length + jsResults.filter((r) => r.success).length;
  const failCount = allCss.filter((r) => !r.success).length + jsResults.filter((r) => !r.success).length;

  return { successCount, failCount };
}

// ========== PACKAGING ==========

// Anything matched here is kept OUT of the production ZIP.
// Patterns are tested against the file/dir name AND each path segment,
// so a bare name like /^docs$/ excludes the whole directory.
const excludePatterns = [
  // --- VCS / dependencies / previous builds ---
  /^\.git$/, /^\.github$/, /^\.gitattributes$/, /^\.gitignore$/, /^node_modules$/, /^build$/,

  // --- OS / editor junk ---
  /^\.DS_Store$/, /^Thumbs\.db$/, /^desktop\.ini$/, /^\.vscode$/, /^\.idea$/,
  /\.log$/, /\.tmp$/, /\.swp$/, /\.swo$/, /~$/, /\.cache$/,

  // --- secrets ---
  // .env and any local override are excluded, but .env.example MUST ship:
  // the cPanel deploy step is "copy .env.example -> .env and fill it in".
  // (The old /^\.env\./ pattern silently excluded .env.example too.)
  // Every .env file except .env.example (.env, .env.local, .env.staging, ...).
  /^\.env(?!\.example$)(\..+)?$/,
  /^\.deploy-manifest$/,
  // Archives and dumps never ship (a forgotten site.zip or db.sql is a full leak).
  /\.(zip|tar|gz|tgz|rar|7z|sql|sqlite)$/,
  // Runtime data: rate-limit buckets, local dry-run mail. Created on the server.
  /^storage$/,

  // --- build inputs: the server runs the compiled min/ output, never the source ---
  /^source$/,              // assets/css/source, assets/js/source
  /^build\.js$/, /^package\.json$/, /^package-lock\.json$/,
  /\.css\.map$/, /\.js\.map$/,
  /^\.editorconfig$/, /^\.nvmrc$/,

  // --- AI tooling + docs: authoring-time only, and they leak internals ---
  /^\.claude$/, /^claude-config$/, /^CLAUDE\.md$/,
  /^PROJECT-NOTES\.md$/, /^PROJECT-NOTES\.template\.md$/,
  /^docs$/, /\.md$/,       // every Markdown file: README, CHANGELOG, runbooks
  /^tests$/,               // the boilerplate's own tests (npm test)

  // --- backup folders created by asset-optimisation skills ---
  /^_backup/,
];

function shouldExclude(filePath, relativePath) {
  const fileName = path.basename(filePath);
  const parts = relativePath.split(path.sep);

  for (const pattern of excludePatterns) {
    if (pattern.test(fileName) || pattern.test(relativePath)) return true;
    for (const part of parts) {
      if (pattern.test(part)) return true;
    }
  }
  return false;
}

function createPackage() {
  return new Promise((resolve, reject) => {
    const projectName = path.basename(__dirname);
    const buildDir = path.join(__dirname, "build");

    if (!fs.existsSync(buildDir)) {
      fs.mkdirSync(buildDir, { recursive: true });
    }

    const timestamp = new Date().toISOString().replace(/[-:]/g, "").replace(/T/, "-").split(".")[0];
    const zipFileName = `${projectName}-${timestamp}.zip`;
    const zipFilePath = path.join(buildDir, zipFileName);

    const output = fs.createWriteStream(zipFilePath);
    const archive = archiver("zip", { zlib: { level: 9 } });

    output.on("close", () => {
      const sizeInMB = (archive.pointer() / 1024 / 1024).toFixed(2);
      console.log(`\n${"=".repeat(50)}`);
      console.log(`  Package: ${zipFileName} (${sizeInMB} MB)`);
      console.log(`  Location: ${path.relative(__dirname, zipFilePath)}`);
      console.log(`${"=".repeat(50)}\n`);
      resolve();
    });

    archive.on("error", (err) => reject(err));
    archive.pipe(output);

    function addFiles(dir, baseDir = __dirname) {
      for (const file of fs.readdirSync(dir)) {
        const filePath = path.join(dir, file);
        const relativePath = path.relative(baseDir, filePath);
        const stat = fs.statSync(filePath);

        if (shouldExclude(filePath, relativePath)) continue;

        if (stat.isDirectory()) {
          addFiles(filePath, baseDir);
        } else {
          archive.file(filePath, { name: relativePath.split(path.sep).join("/") });
        }
      }
    }

    console.log(`\nPackaging ${projectName}...`);
    addFiles(__dirname);
    archive.finalize();
  });
}

// ========== STAGE (for the GitHub deploy workflow) ==========
// Copies exactly what the ZIP would hold into a folder, so CI can hash and
// upload only the files that changed. Same exclude list as the ZIP.
function createStage(targetDir) {
  const target = path.resolve(__dirname, targetDir);
  if (!target.startsWith(path.join(__dirname, "build"))) {
    throw new Error("--stage must point inside build/ (got " + targetDir + ")");
  }
  fs.rmSync(target, { recursive: true, force: true });
  let count = 0;
  (function copy(dir) {
    for (const file of fs.readdirSync(dir)) {
      const filePath = path.join(dir, file);
      const relativePath = path.relative(__dirname, filePath);
      if (shouldExclude(filePath, relativePath)) continue;
      if (fs.statSync(filePath).isDirectory()) {
        copy(filePath);
      } else {
        const dest = path.join(target, relativePath);
        fs.mkdirSync(path.dirname(dest), { recursive: true });
        fs.copyFileSync(filePath, dest);
        count++;
      }
    }
  })(__dirname);
  console.log(`
  Staged ${count} file(s) in ${path.relative(__dirname, target)}`);
}

// ========== CLI ==========

const watchMode = process.argv.includes("--watch");
const packageMode = process.argv.includes("--package");
const stageIndex = process.argv.indexOf("--stage");
const stageDir = stageIndex > -1 ? process.argv[stageIndex + 1] || "build/deploy" : null;
const noBrowserSync = process.argv.includes("--no-sync");

if (watchMode) {
  // Watch patterns: CSS source + JS source + PHP files (for Tailwind class scanning)
  const watchPaths = [
    path.join(srcDir, "**", "*.css"),
    path.join(jsSrcDir, "**", "*.js"),
    path.join(__dirname, "partials", "**", "*.php"),
    path.join(__dirname, "index.php"),
    path.join(__dirname, "thankyou.php"),
    path.join(__dirname, "config", "**", "*.php"),
    path.join(__dirname, "data", "**", "*.php"),
  ];

  const watcher = chokidar.watch(watchPaths, {
    ignored: [
      path.join(__dirname, "assets", "css", "live-edit.css"),
      path.join(__dirname, "assets", "js", "live-edit.js"),
    ],
    ignoreInitial: true,
    usePolling: watchUsePolling,  // true on Windows, false on Mac/Linux
    interval: watchInterval,
  });

  // All CSS files that should trigger a main rebuild when changed
  const allCssFiles = [...importedFiles, ...separateWithTailwind, ...separatePlain, ...inlineCriticalFiles];

  watcher.on("change", async (filePath) => {
    const relativePath = path.relative(__dirname, filePath);
    console.log(`\n  Changed: ${relativePath}`);

    if (filePath.endsWith(".css") && filePath.startsWith(srcDir)) {
      const fileName = path.basename(filePath);

      // Rebuild main if the main file or any imported file changes
      if (fileName === mainFile || importedFiles.includes(fileName)) {
        await compileFile(mainFile, true);
      }

      // Rebuild separately compiled files
      if (separateWithTailwind.includes(fileName) || separatePlain.includes(fileName) || inlineCriticalFiles.includes(fileName)) {
        await compileFile(fileName);
      }

      // If a non-imported CSS file changes (like critical.css), also rebuild main
      // because Tailwind may use @apply or theme values that changed
      if (!importedFiles.includes(fileName) && fileName !== mainFile && allCssFiles.includes(fileName)) {
        await compileFile(mainFile, true);
      }
    } else if (filePath.endsWith(".js") && filePath.includes(path.join("assets", "js", "source"))) {
      const fileName = path.basename(filePath);
      if (jsFiles.includes(fileName)) {
        await compileJS(fileName);
      }
    } else if (filePath.endsWith(".php")) {
      console.log("  Rebuilding CSS (Tailwind class scan)...");
      await compileFile(mainFile, true);
    }
  });

  // Initial build
  console.log("Building + watching...\n");
  buildAll().then(async ({ successCount, failCount }) => {
    console.log(`\n${"=".repeat(50)}`);
    if (failCount === 0) {
      console.log(`  ${successCount} file(s) compiled successfully`);
    } else {
      console.log(`  ${successCount} compiled, ${failCount} failed`);
    }
    console.log(`${"=".repeat(50)}`);
    console.log("\nWatching for changes... (Ctrl+C to stop)\n");

    // Start BrowserSync (unless --no-sync flag)
    if (isDev && !noBrowserSync) {
      const http = require("http");
      const https = require("https");

      function isPortAvailable(port) {
        return new Promise((resolve) => {
          const server = net.createServer();
          server.listen(port, () => {
            server.once("close", () => resolve(true));
            server.close();
          });
          server.on("error", () => resolve(false));
        });
      }

      async function findAvailablePort(startPort = 3000) {
        for (let i = 0; i < 200; i++) {
          if (await isPortAvailable(startPort + i)) return startPort + i;
        }
        return 3999;
      }

      function isUrlReachable(url, timeout = 2000) {
        return new Promise((resolve) => {
          const urlObj = new URL(url);
          const isHttps = urlObj.protocol === "https:";
          const requestModule = isHttps ? https : http;

          const req = requestModule.request({
            hostname: urlObj.hostname,
            port: urlObj.port || (isHttps ? 443 : 80),
            path: urlObj.pathname || "/",
            method: "HEAD",
            timeout,
            rejectUnauthorized: false,
          }, (res) => resolve(res.statusCode < 500));

          req.on("error", () => resolve(false));
          req.on("timeout", () => { req.destroy(); resolve(false); });
          req.end();
        });
      }

      const projectName = path.basename(__dirname);
      // Reserve the BrowserSync port up front so we can mention it in the
      // helpful "subfolder URL" message below if needed.
      const bsPort = await findAvailablePort(3000);

      let proxyUrl;
      let usingCleanVhost = false;

      if (process.env.LOCAL_URL) {
        proxyUrl = process.env.LOCAL_URL;
        console.log(`  Using LOCAL_URL: ${proxyUrl}\n`);
      } else {
        // Detection priority — clean vhost URLs FIRST so we get tidy localhost:3000/
        // instead of localhost:3000/<project-name>/
        const urlsToTest = [
          `http://${projectName}.test`,         // Laragon Pretty URL / mac valet (clean)
          `https://${projectName}.test`,
          `http://${projectName}.local`,         // mac valet alternative (clean)
          `https://${projectName}.local`,
          `http://localhost/${projectName}`,     // subfolder fallback (URL has /project/ prefix)
          `https://localhost/${projectName}`,
        ];

        console.log("  Detecting local server (preferring clean vhost URLs)...");
        let foundUrl = null;
        for (const url of urlsToTest) {
          if (await isUrlReachable(url)) { foundUrl = url; break; }
        }

        if (foundUrl) {
          proxyUrl = foundUrl;
          usingCleanVhost = /\.(test|local)\b/.test(foundUrl);
          console.log(`  Found: ${proxyUrl}`);
          if (!usingCleanVhost) {
            console.log("");
            console.log(`  Heads up: detected a SUBFOLDER URL. Your browser bar will show`);
            console.log(`  http://localhost:${bsPort}/${projectName}/ instead of just http://localhost:${bsPort}/`);
            console.log(`  Fix (recommended): enable a clean local vhost.`);
            console.log(`    • Laragon (Windows):  Menu → Preferences → check "Auto Virtual Hosts"`);
            console.log(`                          (creates ${projectName}.test automatically)`);
            console.log(`    • Mac (Laravel Valet): \`cd ${projectName} && valet link && valet secure\``);
            console.log(`    • Mac (Laravel Herd):  Drag the project folder into Herd`);
            console.log(`    • Manual: set LOCAL_URL=http://your-url before running npm run dev`);
            console.log("");
          } else {
            console.log("");
          }
        } else {
          console.log(`\n  No local server detected!`);
          console.log(`  Start Laragon/XAMPP/WAMP/Valet/Herd, then run: npm run dev`);
          console.log(`  Or set manually: LOCAL_URL=http://your-url npm run dev\n`);
          process.exit(1);
        }
      }

      browserSync.init({
        proxy: { target: proxyUrl, ws: true },
        port: bsPort,
        ui: { port: bsPort + 1 },
        startPath: "/",
        files: [
          "assets/css/min/**/*.css",
          "assets/js/min/**/*.js",
          "assets/css/live-edit.css",
          "assets/js/live-edit.js",
          "*.php",
          "partials/**/*.php",
          "config/**/*.php",
          "data/**/*.php",
        ],
        watchOptions: {
          usePolling: watchUsePolling,         // Polling on Windows only — fast native events on Mac/Linux
          interval: watchInterval,
          awaitWriteFinish: { stabilityThreshold: 150, pollInterval: 100 },
        },
        notify: false,
        open: true,
        reloadOnRestart: true,
        injectChanges: true,                    // CSS hot-injection — keeps scroll/form state on CSS edits
        reloadDelay: 100,
        logLevel: "info",
        logConnections: false,
        logFileChanges: true,
      });

      console.log(`${"=".repeat(50)}`);
      console.log(`  BrowserSync:  http://localhost:${bsPort}/`);
      console.log(`  Proxy target: ${proxyUrl}`);
      console.log(`  Watch mode:   ${watchUsePolling ? "polling (Windows)" : "native FS events (Mac/Linux)"}`);
      console.log(`${"=".repeat(50)}\n`);
    }
  });
} else {
  // One-time build
  console.log(`Building (${isDev ? "dev" : "production"})...\n`);

  buildAll().then(async ({ successCount, failCount }) => {
    console.log(`\n${"=".repeat(50)}`);
    if (failCount === 0) {
      console.log(`  ${successCount} file(s) compiled successfully`);
    } else {
      console.log(`  ${successCount} compiled, ${failCount} failed`);
      process.exit(1);
    }
    console.log(`${"=".repeat(50)}`);

    if (stageDir) {
      try {
        createStage(stageDir);
      } catch (error) {
        console.error(`  Stage failed: ${error.message}`);
        process.exit(1);
      }
    }

    if (packageMode) {
      try {
        await createPackage();
      } catch (error) {
        console.error(`  Package failed: ${error.message}`);
        process.exit(1);
      }
    }
  });
}
