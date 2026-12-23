#!/usr/bin/env node
/**
 * PressQueue Local Print Bridge Agent (Zero-Dependency Silent Hardware Spooler)
 *
 * Usage:
 *   node tools/print-bridge/agent.mjs --url=http://localhost --token=pqb_xxx --printer="Canon_G3010"
 *   node tools/print-bridge/agent.mjs --url=http://localhost --token=pqb_xxx --simulate
 *
 * Streams locked customer PDFs directly to CUPS (Linux/macOS) or Windows spoolers without
 * opening a browser print dialog (Ctrl+P) or leaving loose files on the counter PC.
 */

import { execFile } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);
const AGENT_VERSION = '1.0.0';

function parseArgs(argv) {
  const args = { pollMs: 3000, simulate: false };
  for (const raw of argv) {
    if (raw === '--simulate') {
      args.simulate = true;
    } else if (raw.startsWith('--url=')) {
      args.url = raw.slice(6).replace(/\/+$/, '');
    } else if (raw.startsWith('--token=')) {
      args.token = raw.slice(8);
    } else if (raw.startsWith('--printer=')) {
      args.printer = raw.slice(10);
    } else if (raw.startsWith('--poll=')) {
      args.pollMs = Math.max(1000, Number(raw.slice(7)) || 3000);
    }
  }
  return args;
}

const config = parseArgs(process.argv.slice(2));
if (!config.url || !config.token) {
  console.error('Usage: node tools/print-bridge/agent.mjs --url=<BASE_URL> --token=<PAIRING_TOKEN> [--printer=<OS_QUEUE>] [--simulate]');
  process.exit(1);
}

const headers = {
  Authorization: `Bearer ${config.token}`,
  Accept: 'application/json',
  'Content-Type': 'application/json',
};

async function apiPost(endpoint, payload = {}) {
  const res = await fetch(`${config.url}${endpoint}`, {
    method: 'POST',
    headers,
    body: JSON.stringify(payload),
  });
  if (!res.ok) {
    throw new Error(`HTTP ${res.status} on ${endpoint}: ${await res.text()}`);
  }
  return res.json();
}

function mapCupsMedia(paperSize) {
  const normalized = String(paperSize || 'A4').toLowerCase();
  if (normalized.includes('letter') || normalized.includes('short')) return 'na_letter_8.5x11in';
  if (normalized.includes('legal') || normalized.includes('long') || normalized.includes('folio')) return 'na_legal_8.5x14in';
  return 'iso_a4_210x297mm';
}

async function spoolToHardware(tmpFile, ticket) {
  const printerName = config.printer || ticket.printer_queue;
  const copies = Math.max(1, Number(ticket.copies) || 1);
  const duplex = Boolean(ticket.duplex);
  const isBw = String(ticket.color_mode || 'bw') === 'bw';

  if (config.simulate) {
    console.log(
      `[SIMULATE] Spooling "${ticket.document_name}" (${ticket.order_number}) -> queue="${printerName}" copies=${copies} size=${ticket.paper_size} duplex=${duplex} mode=${ticket.color_mode}`
    );
    await new Promise((r) => setTimeout(r, 800));
    return;
  }

  if (process.platform === 'win32') {
    const settings = [
      `${copies}x`,
      duplex ? 'duplex' : 'simplex',
      isBw ? 'monochrome' : 'color',
    ].join(',');
    try {
      await execFileAsync('SumatraPDF.exe', ['-silent', '-print-to', printerName, '-print-settings', settings, tmpFile]);
    } catch {
      await execFileAsync('powershell.exe', [
        '-NoProfile',
        '-Command',
        `Start-Process -FilePath '${tmpFile.replace(/'/g, "''")}' -Verb PrintTo -ArgumentList '${printerName.replace(/'/g, "''")}' -Wait`,
      ]);
    }
    return;
  }

  // Linux / macOS CUPS lp spooler
  const lpArgs = [
    '-d', printerName,
    '-n', String(copies),
    '-o', `media=${mapCupsMedia(ticket.paper_size)}`,
    '-o', duplex ? 'sides=two-sided-long-edge' : 'sides=one-sided',
    '-o', isBw ? 'ColorModel=Gray' : 'ColorModel=RGB',
    tmpFile,
  ];
  await execFileAsync('lp', lpArgs);
}

async function processJob(job) {
  const tmpFile = path.join(os.tmpdir(), `pressqueue-spool-${job.id}-${Date.now()}.pdf`);
  try {
    await apiPost(`/api/print-bridge/jobs/${job.id}/status`, { status: 'printing' });

    const docRes = await fetch(job.document_url, {
      headers: { Authorization: `Bearer ${config.token}` },
    });
    if (!docRes.ok) {
      throw new Error(`Document stream failed with HTTP ${docRes.status}`);
    }

    const buffer = Buffer.from(await docRes.arrayBuffer());
    fs.writeFileSync(tmpFile, buffer);

    await spoolToHardware(tmpFile, job.job_ticket || {});
    await apiPost(`/api/print-bridge/jobs/${job.id}/status`, { status: 'completed' });
    console.log(`[OK] Job #${job.id} (${job.job_ticket?.order_number ?? 'Order'}) completed.`);
  } catch (err) {
    const message = err instanceof Error ? err.message : String(err);
    console.error(`[FAIL] Job #${job.id}: ${message}`);
    await apiPost(`/api/print-bridge/jobs/${job.id}/status`, {
      status: 'failed',
      error_message: message,
    }).catch(() => {});
  } finally {
    if (fs.existsSync(tmpFile)) {
      fs.unlinkSync(tmpFile);
    }
  }
}

async function loop() {
  console.log(`PressQueue Print Bridge v${AGENT_VERSION} connected to ${config.url} (${config.simulate ? 'SIMULATE' : process.platform})`);
  await apiPost('/api/print-bridge/heartbeat', {
    host_os: `${process.platform}-${os.arch()}`,
    agent_version: AGENT_VERSION,
    device_name: config.printer || null,
    simulated: config.simulate,
  });

  // eslint-disable-next-line no-constant-condition
  while (true) {
    try {
      const data = await apiPost('/api/print-bridge/jobs/next');
      if (data && data.job) {
        await processJob(data.job);
      }
    } catch (err) {
      console.error('[POLL ERROR]', err instanceof Error ? err.message : String(err));
    }
    await new Promise((r) => setTimeout(r, config.pollMs));
  }
}

loop().catch((err) => {
  console.error('[FATAL]', err);
  process.exit(1);
});
