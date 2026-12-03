import React from 'react';

/**
 * The plugin's AI-traffic screen, in its WordPress-admin look: which agents came, what they
 * searched for (and which searches found nothing), which pages they read and which assistants
 * sent people. Every figure is a field the plugin really records (class-afs-analytics.php);
 * the numbers themselves are example data and say so.
 */

const BLUE = '#2271b1';
const card: React.CSSProperties = { background: '#fff', border: '1px solid #dcdcde', borderRadius: 4, padding: '12px 14px' };
const h: React.CSSProperties = { fontSize: 11, fontWeight: 600, color: '#1d2327', textTransform: 'uppercase', letterSpacing: '.04em', margin: '0 0 10px' };
const mono: React.CSSProperties = { fontFamily: 'ui-monospace, Menlo, Consolas, monospace' };

const AGENTS: [string, string, number][] = [
  ['ChatGPT-User', 'live answers', 2412],
  ['OAI-SearchBot', 'ChatGPT search', 1630],
  ['PerplexityBot', 'Perplexity search', 986],
  ['Claude-User', 'live answers', 644],
  ['GPTBot', 'training', 540],
];
const SEARCHES: [string, string, number, number][] = [
  ['trail running shoes 42', 'ChatGPT-User', 214, 18],
  ['garmin venu 3', 'PerplexityBot', 131, 2],
  ['waterproof jacket women', 'Claude-User', 96, 11],
  ['gore-tex jacket', 'ChatGPT-User', 74, 0],
  ['gift under 50 eur', 'ChatGPT-User', 52, 37],
  ['merino socks', 'PerplexityBot', 31, 0],
];
const PAGES: [string, number][] = [['/product/garmin-venu-3', 812], ['/shop/running', 604], ['/returns-policy', 288]];
const SENT: [string, number][] = [['ChatGPT', 320], ['Perplexity', 76], ['Gemini', 41]];

export function AgentTraffic() {
  const total = AGENTS.reduce((a, [, , n]) => a + n, 0);
  const max = AGENTS[0][2];
  return (
    <div className="mock-frame">
      <div className="mock-bar">
        <span className="label">wp-admin / Welcomat / <span style={{ color: 'var(--ink)' }}>AI traffic</span></span>
        <span className="label label-clay flex-shrink-0">Example data</span>
      </div>
      <div style={{ padding: 14, background: '#f0f0f1', color: '#1d2327', fontSize: 12.5, fontFamily: '-apple-system, "Segoe UI", Roboto, sans-serif', display: 'grid', gap: 12 }}>
        <div className="grid grid-cols-1 md:grid-cols-[5fr_7fr]" style={{ gap: 12 }}>
          <div style={card}>
            <p style={h}>AI agents · last 30 days</p>
            <p style={{ margin: '0 0 10px' }}>
              <b style={{ fontSize: 22 }}>{total.toLocaleString('en')}</b> <span style={{ color: '#50575e' }}>visits</span>
              <span style={{ color: '#007017', fontWeight: 600, marginLeft: 8, fontSize: 11.5 }}>5,980 verified</span>
            </p>
            {AGENTS.map(([name, what, n]) => (
              <div key={name} style={{ marginBottom: 8 }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
                  <span><span style={mono}>{name}</span> <span style={{ color: '#8c8f94', fontSize: 11 }}>{what}</span></span>
                  <b>{n.toLocaleString('en')}</b>
                </div>
                <div style={{ height: 6, background: '#f0f0f1', marginTop: 3 }}><div style={{ height: 6, width: `${(n / max) * 100}%`, background: BLUE }} /></div>
              </div>
            ))}
          </div>
          <div style={card}>
            <p style={h}>What agents searched for</p>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
              <thead>
                <tr style={{ color: '#8c8f94', fontSize: 10.5, textAlign: 'left' }}>
                  <th style={{ fontWeight: 500, paddingBottom: 4 }}>Search</th><th style={{ fontWeight: 500 }}>Most by</th>
                  <th style={{ fontWeight: 500, textAlign: 'right', paddingLeft: 8 }}>Times</th><th style={{ fontWeight: 500, textAlign: 'right', paddingLeft: 8 }}>Found</th>
                </tr>
              </thead>
              <tbody>
                {SEARCHES.map(([term, by, n, found]) => (
                  <tr key={term} style={{ borderTop: '1px solid #f0f0f1', background: found ? undefined : '#fcf0f1' }}>
                    <td style={{ padding: '5px 4px 5px 0' }}>“{term}”</td>
                    <td style={{ ...mono, fontSize: 11, color: '#50575e' }}>{by}</td>
                    <td style={{ textAlign: 'right', paddingLeft: 8 }}>{n}</td>
                    <td style={{ textAlign: 'right', paddingLeft: 8, fontWeight: 600, color: found ? '#007017' : '#b32d2e' }}>{found ? found : 'none'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            <p style={{ margin: '8px 0 0', color: '#b32d2e', fontSize: 11.5 }}>2 searches found nothing — demand your catalogue does not meet yet.</p>
          </div>
        </div>
        <div className="grid grid-cols-1 md:grid-cols-2" style={{ gap: 12 }}>
          <div style={card}>
            <p style={h}>Pages agents read</p>
            {PAGES.map(([p, n]) => <div key={p} style={{ display: 'flex', justifyContent: 'space-between', padding: '2px 0' }}><span style={{ ...mono, color: BLUE, fontSize: 11.5 }}>{p}</span><span style={{ color: '#50575e' }}>{n}</span></div>)}
          </div>
          <div style={card}>
            <p style={h}>People sent by AI assistants</p>
            {SENT.map(([s, n]) => <div key={s} style={{ display: 'flex', justifyContent: 'space-between', padding: '2px 0' }}><span>{s}</span><span style={{ color: '#007017', fontWeight: 600 }}>{n}</span></div>)}
          </div>
        </div>
      </div>
    </div>
  );
}
