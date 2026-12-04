'use strict';

const sources = {
  'the-djmaze/snappymail': '9cg5-w57w-g5f8 fxmr-mpr7-79vr q76m-wrw4-pc7q 9853-fxm4-342h 96vj-h5r9-46qw 7463-5wp4-wx54 9cmw-3ghj-9q55 35m9-73cf-crcg crj4-pmx2-cxqm wxf6-3mh5-rcj6 j9c4-gf64-rph2 xpr6-5vj6-wq26 9p4x-xp46-hxrh wq6r-r5m6-485g cjq6-6gwv-qxjj 2rq7-79vp-ffxm',
  'kimusan/Tachyon': '3w5p-7qc3-89gm 323m-8c8g-6xwj 2r3w-3qmp-ppf2 w5qm-c43v-c7cq vqwv-r925-cmrq gc87-g2gf-xj6q 5r45-3mqm-hcvg jv59-gxc5-j32h h4wv-242f-p78v w9rm-x655-c746 hw3w-q265-5c4j 2r5f-w35w-5fjf 794c-3733-h9mq 92qg-8v85-4rpc 8gqc-2rq5-57j6 xqxm-5325-888x',
};
// Conservative cutoff for the 0.1.18 review: flag even same-day revisions.
const cutoff = Date.parse('2026-12-03T00:00:00Z');
const target = 'oe79/NextSnapMail';
const origin = 'https://api.github.com';

function pending(repo, items, sent = '') {
  const baseline = new Set(sources[repo].split(' ').map(id => 'GHSA-' + id));
  const result = new Map();
  for (const item of items) {
    if (item.state !== 'published' || item.withdrawn_at) continue;
    const id = item.ghsa_id;
    const date = Date.parse(item.updated_at ?? item.published_at);
    if (!/^GHSA-[a-z0-9]{4}(?:-[a-z0-9]{4}){2}$/.test(id) || !Number.isFinite(date)) {
      throw new Error('Public advisory has unexpected metadata');
    }
    if (baseline.has(id) && date < cutoff) continue;
    const marker = `<!-- upstream-security:${repo}:${id}:${new Date(date).toISOString()} -->`;
    if (!sent.includes(marker)) {
      const severity = ['low', 'medium', 'high', 'critical'].includes(item.severity) ? item.severity : 'not rated';
      result.set(marker, { id, marker, severity, date, url: `https://github.com/${repo}/security/advisories/${id}` });
    }
  }
  return [...result.values()];
}

async function request(url, token, body) {
  const res = await fetch(url, {
    signal: AbortSignal.timeout(20000),
    redirect: 'error',
    method: body === undefined ? 'GET' : 'POST',
    headers: {
      Accept: 'application/vnd.github+json',
      'X-GitHub-Api-Version': '2022-11-28',
      ...(token ? { Authorization: 'Bearer ' + token } : {}),
      ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  if (!res.ok) throw new Error(`GitHub API ${res.status} for ${new URL(url).pathname}`);
  return { data: await res.json(), link: res.headers.get('link') };
}

async function list(path, query, token) {
  let url = new URL(path + '?' + query, origin);
  const seen = new Set();
  const items = [];
  while (url) {
    if (url.origin !== origin || url.pathname !== path || seen.has(url.href) || seen.size >= 100) {
      throw new Error('Unexpected GitHub pagination link');
    }
    seen.add(url.href);
    const { data, link } = await request(url, token);
    if (!Array.isArray(data)) throw new Error('Expected a GitHub list response');
    items.push(...data);
    const next = link?.match(/<([^>]+)>;\s*rel="next"/)?.[1];
    url = next ? new URL(next, origin) : null;
  }
  return items;
}

async function main(dryRun) {
  const { GITHUB_TOKEN: token, TRACKING_ISSUE: issue, GITHUB_REPOSITORY: repo } = process.env;
  let commentsPath, sent = '';
  if (!dryRun) {
    if (repo !== target || !token || !/^[1-9][0-9]*$/.test(issue ?? '')) {
      throw new Error('Configure UPSTREAM_ADVISORY_ISSUE with the open monitoring issue number.');
    }
    const issuePath = `/repos/${target}/issues/${issue}`;
    const { data } = await request(origin + issuePath, token);
    if (data.state !== 'open' || data.pull_request) throw new Error('Monitoring target must be an open issue');
    commentsPath = issuePath + '/comments';
    const comments = await list(commentsPath, 'per_page=100', token);
    sent = comments.filter(c => c.user?.login === 'github-actions[bot]').map(c => c.body ?? '').join('\n');
  }
  const groups = await Promise.all(Object.keys(sources).map(async source => {
    const data = await list(`/repos/${source}/security-advisories`, 'state=published&per_page=100', token);
    if (!data.length) throw new Error(`No public advisories returned for ${source}; check API access.`);
    return pending(source, data, sent);
  }));
  const notices = groups.flat().sort((a, b) => b.date - a.date || a.id.localeCompare(b.id));
  if (!notices.length) return console.log('No new or updated public upstream advisories.');
  // Only public IDs, severity, and links; never post advisory bodies or infer applicability.
  for (let offset = 0; offset < notices.length; offset += 40) {
    const batch = notices.slice(offset, offset + 40);
    const body = [
      'New or updated public upstream advisories: applicability to NextSnapMail has not been assessed.',
      ...batch.map(n => `- [${n.id}](${n.url}) — upstream severity: ${n.severity}`),
      ...batch.map(n => n.marker),
    ].join('\n');
    if (dryRun) console.log(body);
    else await request(origin + commentsPath, token, { body });
  }
}

module.exports = { pending };
if (require.main === module) {
  main(process.argv.includes('--dry-run')).catch(error => {
    console.error(error.message);
    process.exitCode = 1;
  });
}
