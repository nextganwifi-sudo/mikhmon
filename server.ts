import express from 'express';
import type { Request, Response } from 'express';
import http from 'http';
import net from 'net';
import { spawn } from 'child_process';
import type { ChildProcess } from 'child_process';
import path from 'path';
import fs from 'fs';
import zlib from 'zlib';

const PORT = Number(process.env.PORT) || 3000;
const PHP_PORT = Number(process.env.PHP_PORT) || 9009;
const MIKHMON_ROOT = fs.existsSync(path.resolve(process.cwd(), 'mikhmon'))
  ? path.resolve(process.cwd(), 'mikhmon')
  : process.cwd();
const UPSTREAM_MIRROR_ROOT = path.resolve(process.cwd(), 'mikhmonv3-upstream');
const BUNDLED_PHP_BIN = path.resolve(process.cwd(), '.php-runtime', 'php');
const BUNDLED_PHP_WRAPPER = path.resolve(process.cwd(), '.php-runtime', 'php-wrapper.sh');
const TMP_PHP_DIR = '/tmp/ngw-php-runtime';
const TMP_PHP_BIN = path.join(TMP_PHP_DIR, 'php');

function syncUpstreamMirrorAsync(): void {
  if (!fs.existsSync(MIKHMON_ROOT) || fs.existsSync(path.join(UPSTREAM_MIRROR_ROOT, 'index.php'))) {
    return;
  }
  const child = spawn(
    'sh',
    ['-c', `mkdir -p "${UPSTREAM_MIRROR_ROOT}" && cp -r "${MIKHMON_ROOT}/." "${UPSTREAM_MIRROR_ROOT}/"`],
    { stdio: 'ignore' }
  );
  child.on('error', () => {});
}

function ensureExecutablePhp(candidate: string): string | null {
  try {
    if (!fs.existsSync(candidate)) {
      return null;
    }
    try {
      fs.accessSync(candidate, fs.constants.X_OK);
      return candidate;
    } catch {
      try {
        fs.chmodSync(candidate, 0o755);
        fs.accessSync(candidate, fs.constants.X_OK);
        return candidate;
      } catch {
        fs.mkdirSync(TMP_PHP_DIR, { recursive: true });
        fs.copyFileSync(candidate, TMP_PHP_BIN);
        fs.chmodSync(TMP_PHP_BIN, 0o755);
        fs.accessSync(TMP_PHP_BIN, fs.constants.X_OK);
        return TMP_PHP_BIN;
      }
    }
  } catch {
    return null;
  }
}

function findExistingPhpBinary(): string | null {
  const candidates = [
    BUNDLED_PHP_BIN,
    BUNDLED_PHP_WRAPPER,
    TMP_PHP_BIN,
    '/usr/bin/php',
    '/usr/bin/php8.3',
    '/usr/bin/php8.2',
    '/usr/bin/php8.1',
    '/usr/local/bin/php',
  ];
  for (const candidate of candidates) {
    const resolved = ensureExecutablePhp(candidate);
    if (resolved) {
      return resolved;
    }
  }
  return null;
}

async function downloadStaticPhpToTmp(): Promise<string | null> {
  try {
    const arch = process.arch === 'arm64' ? 'aarch64' : 'x86_64';
    const url = `https://dl.static-php.dev/static-php-cli/common/php-8.2.32-cli-linux-${arch}.tar.gz`;
    fs.mkdirSync(TMP_PHP_DIR, { recursive: true });
    const tgzPath = path.join(TMP_PHP_DIR, 'php.tar.gz');
    const resp = await fetch(url, { signal: AbortSignal.timeout(30000) });
    if (!resp.ok) {
      return null;
    }
    const buf = Buffer.from(await resp.arrayBuffer());
    fs.writeFileSync(tgzPath, buf);
    await new Promise<void>((resolve, reject) => {
      const tar = spawn('tar', ['-xzf', tgzPath, '-C', TMP_PHP_DIR], { stdio: 'ignore' });
      tar.on('error', reject);
      tar.on('exit', (code) => (code === 0 ? resolve() : reject(new Error(`tar exited with ${code}`))));
    });
    try {
      fs.unlinkSync(tgzPath);
    } catch {}
    return ensureExecutablePhp(TMP_PHP_BIN);
  } catch (err) {
    console.error('Static PHP download fallback failed:', err instanceof Error ? err.message : String(err));
    return null;
  }
}

async function installPhpAsync(): Promise<string | null> {
  const existing = findExistingPhpBinary();
  if (existing) {
    return existing;
  }

  const staticPhp = await downloadStaticPhpToTmp();
  if (staticPhp) {
    return staticPhp;
  }

  const isRoot = typeof process.getuid === 'function' && process.getuid() === 0;
  if (!isRoot) {
    return null;
  }

  return new Promise((resolve) => {
    const installScript = `
      while pgrep -x apt-get >/dev/null 2>&1 || pgrep -x dpkg >/dev/null 2>&1; do
        sleep 1
      done
      if [ ! -x /usr/bin/php ] && [ ! -x /usr/bin/php8.2 ]; then
        if [ -f /etc/apt/sources.list.d/debian.sources ]; then
          rm -f /etc/apt/sources.list /var/lib/apt/lists/*ubuntu* 2>/dev/null || true
        fi
        DEBIAN_FRONTEND=noninteractive dpkg --configure -a 2>/dev/null || true
        if ! ls /var/lib/apt/lists/*debian* >/dev/null 2>&1; then
          DEBIAN_FRONTEND=noninteractive apt-get update
        fi
        DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \\
          -o Dpkg::Options::="--force-confdef" \\
          -o Dpkg::Options::="--force-confold" \\
          php-cli php-gd php-mbstring php-curl php-xml php-zip
      fi
    `;

    const child = spawn('sh', ['-c', installScript], {
      stdio: 'inherit',
    });

    child.on('close', () => {
      resolve(findExistingPhpBinary());
    });

    child.on('error', () => {
      resolve(findExistingPhpBinary());
    });
  });
}

let phpProcess: ChildProcess | null = null;
let phpServerReady = false;
let phpStarting = false;
let phpRestartTimer: ReturnType<typeof setTimeout> | null = null;
let phpFailureCount = 0;

function schedulePhpRestart(): void {
  if (phpRestartTimer) {
    return;
  }
  const delayMs = Math.min(10000, 500 * Math.pow(2, Math.min(phpFailureCount, 4)));
  phpRestartTimer = setTimeout(() => {
    phpRestartTimer = null;
    startPhpServer().catch((err) => {
      console.error('PHP restart error:', err instanceof Error ? err.message : String(err));
    });
  }, delayMs);
}

function checkPhpPortOpen(): Promise<boolean> {
  return new Promise((resolve) => {
    const socket = new net.Socket();
    let settled = false;
    const done = (ok: boolean) => {
      if (!settled) {
        settled = true;
        socket.destroy();
        resolve(ok);
      }
    };
    socket.setTimeout(300);
    socket.once('connect', () => done(true));
    socket.once('timeout', () => done(false));
    socket.once('error', () => done(false));
    socket.connect(PHP_PORT, '127.0.0.1');
  });
}

async function waitForPhpReady(maxWaitMs = 25000): Promise<boolean> {
  if (phpServerReady && (await checkPhpPortOpen())) {
    return true;
  }
  const start = Date.now();
  while (Date.now() - start < maxWaitMs) {
    if (await checkPhpPortOpen()) {
      phpServerReady = true;
      return true;
    }
    await new Promise((r) => setTimeout(r, 150));
  }
  return false;
}

async function startPhpServer(): Promise<void> {
  if (phpStarting) {
    return;
  }
  phpStarting = true;
  try {
    const cmd = await installPhpAsync();
    if (!cmd) {
      phpFailureCount++;
      console.error('PHP runtime binary not found and could not be provisioned.');
      schedulePhpRestart();
      return;
    }

    const env: NodeJS.ProcessEnv = {
      ...process.env,
      PHP_CLI_SERVER_WORKERS: '8',
    };

    const args = [
      '-d', 'display_errors=0',
      '-d', 'error_reporting=0',
      '-d', 'upload_max_filesize=256M',
      '-d', 'post_max_size=260M',
      '-d', 'max_execution_time=120',
      '-d', 'default_socket_timeout=3',
      '-d', 'session.gc_maxlifetime=86400',
      '-S', `127.0.0.1:${PHP_PORT}`,
      '-t', MIKHMON_ROOT,
    ];

    const proc = spawn(cmd, args, {
      cwd: MIKHMON_ROOT,
      env,
      stdio: ['ignore', 'ignore', 'pipe'],
    });
    phpProcess = proc;

    if (proc.stderr) {
      proc.stderr.on('data', () => {});
    }

    proc.on('error', (err) => {
      console.error('PHP server spawn error:', err.message);
      phpServerReady = false;
      if (phpProcess === proc) {
        phpProcess = null;
      }
      phpFailureCount++;
      schedulePhpRestart();
    });

    proc.on('exit', (code, signal) => {
      phpServerReady = false;
      if (phpProcess === proc) {
        phpProcess = null;
      }
      if (code !== 0 && code !== null) {
        phpFailureCount++;
        console.error(`PHP server exited with code ${code}${signal ? ` (${signal})` : ''}`);
      }
      schedulePhpRestart();
    });

    const ready = await waitForPhpReady(10000);
    if (ready) {
      phpFailureCount = 0;
    }
  } finally {
    phpStarting = false;
  }
}

function isBlockedPrivatePath(rawUrlPath: string): boolean {
  const pathOnly = rawUrlPath.split('?')[0];
  let decoded = pathOnly;
  try {
    decoded = decodeURIComponent(pathOnly);
  } catch {
    return true;
  }
  const normalized = decoded.replace(/\/+/g, '/');
  if (normalized.includes('..')) {
    return true;
  }
  if (/^\/(include|data|backups|deploy|\.git|\.aistudio|\.env)(\/|$)/i.test(normalized)) {
    return true;
  }
  if (/^\/uploads\/(reseller|admin)-templates(\/|$)/i.test(normalized)) {
    return true;
  }
  if (/^\/uploads\/.*\.(php[0-9]?|phtml|phar|cgi|pl|sh)$/i.test(normalized)) {
    return true;
  }
  if (/^\/voucher\/(?!index\.php$|print\.php$|printbt\.php$|vpreview\.php$).*\.(php[0-9]?|phtml|phar|cgi|pl|sh)$/i.test(normalized)) {
    return true;
  }
  if (/\/\.(?!well-known\/)/i.test(normalized)) {
    return true;
  }
  return false;
}

function isServiceWorkerPath(rawUrlPath: string): boolean {
  const pathOnly = rawUrlPath.split('?')[0].toLowerCase();
  return pathOnly === '/sw.js';
}

function isManifestPath(rawUrlPath: string): boolean {
  const pathOnly = rawUrlPath.split('?')[0].toLowerCase();
  return pathOnly === '/manifest.webmanifest';
}

function isStaticAssetPath(rawUrlPath: string): boolean {
  const pathOnly = rawUrlPath.split('?')[0].toLowerCase();
  if (pathOnly === '/offline.html' || pathOnly === '/manifest.webmanifest') {
    return true;
  }
  return /\.(css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|otf|map|webmanifest)$/.test(pathOnly);
}

function isCompressibleContentType(ct: string | string[] | undefined): boolean {
  if (!ct) return false;
  const val = (Array.isArray(ct) ? ct.join(';') : ct).toLowerCase();
  return (
    val.includes('text/') ||
    val.includes('javascript') ||
    val.includes('json') ||
    val.includes('manifest') ||
    val.includes('svg+xml')
  );
}

function rewriteSetCookieForIframe(cookieHeader: string | string[] | undefined, isIframeHttps: boolean): string[] | undefined {
  if (!cookieHeader) return undefined;
  const cookies = Array.isArray(cookieHeader) ? cookieHeader : [cookieHeader];
  if (!isIframeHttps) {
    return cookies;
  }
  return cookies.map((cookie) => {
    let updated = cookie.replace(/;\s*SameSite=(Lax|Strict|None)/gi, '');
    updated = updated.replace(/;\s*Secure/gi, '');
    updated = updated.replace(/;\s*Partitioned/gi, '');
    return `${updated}; SameSite=None; Secure; Partitioned`;
  });
}

function collectRequestBody(req: Request): Promise<Buffer> {
  return new Promise((resolve, reject) => {
    const chunks: Buffer[] = [];
    req.on('data', (chunk) => chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk)));
    req.on('end', () => resolve(Buffer.concat(chunks)));
    req.on('error', (err) => reject(err));
  });
}

async function main() {
  const app = express();
  app.disable('x-powered-by');

  app.use(async (req: Request, res: Response) => {
    const forwardedProto = (req.headers['x-forwarded-proto'] as string) || '';
    const forwardedHost = (req.headers['x-forwarded-host'] as string) || '';
    const isIframeHttps =
      forwardedProto.toLowerCase().includes('https') ||
      forwardedHost.includes('.run.app') ||
      forwardedHost.includes('.google.com') ||
      req.secure;

    let targetPath = req.originalUrl || req.url || '/';
    if (targetPath === '/mikhmon') {
      targetPath = '/';
    } else if (targetPath.startsWith('/mikhmon/')) {
      targetPath = targetPath.slice('/mikhmon'.length);
    }

    if (isBlockedPrivatePath(targetPath)) {
      res.status(404).send('Not Found');
      return;
    }

    let bodyBuf: Buffer;
    try {
      bodyBuf = await collectRequestBody(req);
    } catch {
      if (!res.headersSent) {
        res.status(400).end();
      }
      return;
    }

    await waitForPhpReady(25000);

    const forwardHeaders: http.OutgoingHttpHeaders = {
      ...req.headers,
      host: req.headers.host || `127.0.0.1:${PORT}`,
      connection: 'close',
      'x-forwarded-proto': isIframeHttps ? 'https' : 'http',
      'x-forwarded-for': (req.headers['x-forwarded-for'] as string) || req.socket.remoteAddress || '127.0.0.1',
    };
    delete forwardHeaders['accept-encoding'];
    if (bodyBuf.length > 0) {
      forwardHeaders['content-length'] = String(bodyBuf.length);
    }

    const options: http.RequestOptions = {
      hostname: '127.0.0.1',
      port: PHP_PORT,
      path: targetPath,
      method: req.method,
      headers: forwardHeaders,
    };

    const attemptProxy = (attempt: number) => {
      const proxyReq = http.request(options, (proxyRes) => {
        const headers: http.OutgoingHttpHeaders = { ...proxyRes.headers };

        if (headers['set-cookie']) {
          headers['set-cookie'] = rewriteSetCookieForIframe(headers['set-cookie'], isIframeHttps);
        }

        const isSw = isServiceWorkerPath(targetPath);
        const isManifest = isManifestPath(targetPath);
        const isPwaJs = targetPath.includes('ngw-pwa.js');

        if (isSw || isPwaJs) {
          headers['content-type'] = 'application/javascript; charset=utf-8';
          headers['cache-control'] = 'no-cache, no-store, must-revalidate, max-age=0';
          if (isSw) {
            headers['service-worker-allowed'] = '/';
          }
        } else if (isManifest) {
          headers['content-type'] = 'application/manifest+json; charset=utf-8';
          headers['cache-control'] = 'public, max-age=3600';
        } else if (!isStaticAssetPath(targetPath)) {
          headers['cache-control'] = 'no-store, no-cache, must-revalidate, max-age=0, private';
          headers['pragma'] = 'no-cache';
          headers['vary'] = 'Cookie, Accept-Encoding';
        } else {
          headers['cache-control'] = 'public, max-age=86400';
          headers['vary'] = 'Accept-Encoding';
        }

        delete headers['transfer-encoding'];
        delete headers['connection'];
        delete headers['keep-alive'];
        delete headers['x-frame-options'];

        const acceptEncoding = String(req.headers['accept-encoding'] || '').toLowerCase();
        const shouldGzip =
          req.method !== 'HEAD' &&
          acceptEncoding.includes('gzip') &&
          !headers['content-encoding'] &&
          isCompressibleContentType(headers['content-type']);

        if (shouldGzip) {
          const chunks: Buffer[] = [];
          proxyRes.on('data', (chunk) => {
            chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk));
          });
          proxyRes.on('end', () => {
            const rawBody = Buffer.concat(chunks);
            if (rawBody.length < 1024) {
              headers['content-length'] = String(rawBody.length);
              res.writeHead(proxyRes.statusCode || 200, headers);
              res.end(rawBody);
              return;
            }
            zlib.gzip(rawBody, { level: 6 }, (err, gzBody) => {
              if (err || !gzBody) {
                headers['content-length'] = String(rawBody.length);
                res.writeHead(proxyRes.statusCode || 200, headers);
                res.end(rawBody);
                return;
              }
              headers['content-encoding'] = 'gzip';
              headers['content-length'] = String(gzBody.length);
              res.writeHead(proxyRes.statusCode || 200, headers);
              res.end(gzBody);
            });
          });
        } else {
          res.writeHead(proxyRes.statusCode || 200, headers);
          proxyRes.pipe(res, { end: true });
        }
      });

      proxyReq.on('error', async () => {
        phpServerReady = false;
        if (!res.headersSent && attempt < 25) {
          await new Promise((r) => setTimeout(r, 200));
          await waitForPhpReady(5000);
          attemptProxy(attempt + 1);
          return;
        }
        if (!res.headersSent) {
          res.status(502).send('NextGan WiFi Solution server is starting up, please refresh in a moment.');
        }
      });

      if (bodyBuf.length > 0) {
        proxyReq.write(bodyBuf);
      }
      proxyReq.end();
    };

    attemptProxy(1);
  });

  // Bind port 3000 immediately so the dev server health check always succeeds right away
  app.listen(PORT, '0.0.0.0', () => {
    console.log(`NextGan WiFi Solution Server running on http://0.0.0.0:${PORT}`);
  });

  syncUpstreamMirrorAsync();
  startPhpServer().catch(() => {});
}

main().catch((err) => {
  console.error('Fatal startup error:', err);
  process.exit(1);
});
