/**
 * @license
 * SPDX-License-Identifier: Apache-2.0
 */

import React, { useState, useEffect, FormEvent, ReactNode, Suspense, lazy } from 'react';
import { absUrl, withBase, STATIC } from './utils/base';
import { runAudit, AuditError, AuditErrorKind, AUDIT_STEPS, baseChecks, checkCopy, diagnose } from './data/auditConfig';
import { AuditResult, AuditCheck } from './types';
import { PluginDashboard } from './PluginDashboard';
import { Certificate } from './Certificate';
import { Pricing } from './Pricing';
import { Directory } from './Directory';
import { PluginShots } from './PluginShots';
import { AgentTraffic } from './AgentTraffic';
import { normalizeDomain } from './utils/badge';
import { useT } from './i18n';
import { SectionHead, Dashes, DetectLabel, Logo, useReveal } from './ui';
import heroImage from './assets/claudia-chrome.webp';

// Internal vendor tool: only the Node build ships it. The literal env check lets
// Vite drop the whole chunk from static builds.
const LicenseGenerator = import.meta.env.VITE_STATIC !== '1'
  ? lazy(() => import('./LicenseGenerator').then(m => ({ default: m.LicenseGenerator })))
  : null;

type Mode = 'analyzer' | 'plugin' | 'certificate' | 'directory' | 'generator';

export default function App() {
  const [appMode, setAppMode] = useState<Mode>(
    !STATIC && LicenseGenerator && typeof window !== 'undefined' && window.location.hash === '#generator' ? 'generator' : 'analyzer'
  );
  const [url, setUrl] = useState('');
  const [appState, setAppState] = useState<'idle' | 'scanning' | 'results'>('idle');
  const [step, setStep] = useState(0);
  const [result, setResult] = useState<AuditResult | null>(null);
  const [error, setError] = useState<AuditErrorKind | null>(null);

  const runFor = async (raw: string) => {
    let formattedUrl = raw.trim();
    if (!formattedUrl) return;
    if (!/^https?:\/\//i.test(formattedUrl)) formattedUrl = 'https://' + formattedUrl;
    setUrl(formattedUrl);
    setAppState('scanning');
    setStep(0);
    setResult(null);
    setError(null);
    try {
      const res = await runAudit(formattedUrl, setStep);
      setResult(res);
      setAppState('results');
      window.scrollTo(0, 0);
      // Shareable report URL — anyone opening it re-runs the same audit live.
      window.history.replaceState(null, '', withBase('/') + '?audit=' + encodeURIComponent(normalizeDomain(formattedUrl)));
    } catch (e) {
      console.error(e);
      setError(e instanceof AuditError ? e.kind : 'server');
      setAppState('idle');
    }
  };

  // Deep-linked audits: /?audit=store.com auto-runs on load.
  useEffect(() => {
    const p = new URLSearchParams(window.location.search).get('audit');
    if (p) runFor(p);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const startAudit = (e: FormEvent) => { e.preventDefault(); if (url) runFor(url); };
  const reset = () => {
    setAppMode('analyzer'); setAppState('idle'); setUrl(''); setResult(null); setError(null);
    window.history.replaceState(null, '', withBase('/'));
    window.scrollTo(0, 0);
  };
  const go = (m: Mode) => { setAppMode(m); window.scrollTo(0, 0); };

  if (appMode === 'plugin') {
    return <PluginDashboard onExit={() => go('analyzer')} />;
  }

  const bar = (
    <TopBar
      onHome={appMode === 'analyzer' ? reset : () => go('analyzer')}
      onPlugin={() => go('plugin')}
      onDirectory={() => go('directory')}
      onNewAudit={appMode === 'analyzer' && appState === 'results' ? reset : undefined}
    />
  );

  let body: ReactNode;
  if (appMode === 'directory') {
    body = <Directory onBack={() => go('analyzer')} />;
  } else if (appMode === 'generator' && LicenseGenerator) {
    body = <Suspense fallback={null}><LicenseGenerator onBack={() => go('analyzer')} /></Suspense>;
  } else if (appMode === 'certificate' && result) {
    body = <Certificate domain={normalizeDomain(result.url)} score={result.totalScore} eligible={result.pluginDetected} onBack={() => go('analyzer')} />;
  } else if (appState === 'scanning') {
    body = <ScanningView url={url} step={step} />;
  } else if (appState === 'results' && result) {
    body = result.read
      ? <ResultsView result={result} onCertify={() => go('certificate')} />
      : <UnreadView result={result} onReset={reset} />;
  } else {
    body = <IdleView url={url} setUrl={setUrl} onStart={startAudit} error={error} />;
  }

  return (
    <div className="shell">
      {bar}
      <main className="wrap pb-24">{body}</main>
      <Footer />
    </div>
  );
}

function TopBar({ onHome, onPlugin, onDirectory, onNewAudit }: { onHome: () => void; onPlugin: () => void; onDirectory: () => void; onNewAudit?: () => void }) {
  const { t } = useT();
  const links = (
    <>
      <button type="button" onClick={onDirectory} className="nav-link">{t.nav.directory}</button>
      <button type="button" onClick={onPlugin} className="nav-link">{t.nav.plugin}</button>
      {onNewAudit && <button type="button" onClick={onNewAudit} className="nav-link" style={{ color: 'var(--clay2)' }}>{t.nav.newAudit}</button>}
    </>
  );
  return (
    <header className="topbar">
      <div className="wrap">
        <div className="topbar-row">
          <button type="button" className="wordmark" onClick={onHome} aria-label={t.nav.home}>
            <Logo />
            <span className="wordmark-tld">{t.nav.product}</span>
          </button>
          <div className="nav">
            <nav className="hidden md:flex items-center gap-[26px]">{links}</nav>
          </div>
        </div>
        <nav className="subnav md:hidden">{links}</nav>
      </div>
    </header>
  );
}

/**
 * Where a merchant asks for the done-for-you setup: a mailto: or contact-page URL. Empty hides the link
 * (the offer text still shows) until the address is decided.
 */
const SETUP_CONTACT = '';

/** The two free downloads; the shop's own platform first when known. */
function Downloads({ first = 'woo' }: { first?: 'woo' | 'presta' }) {
  const { t } = useT();
  const woo = <a key="woo" href={withBase('/api/download-plugin')} className={`btn ${first === 'woo' ? 'btn-primary' : ''}`}>{t.common.getWoo}</a>;
  const presta = <a key="presta" href={withBase('/api/download-prestashop')} className={`btn ${first === 'presta' ? 'btn-primary' : ''}`}>{t.common.getPresta}</a>;
  return <div className="flex flex-wrap gap-2">{first === 'presta' ? [presta, woo] : [woo, presta]}</div>;
}

function Footer() {
  const { t } = useT();
  return (
    <footer className="border-t border-line">
      <div className="wrap py-7 flex flex-wrap items-center justify-between gap-4">
        <span className="label label-dim">
          <Logo className="logo-sm" /> · {t.common.tagline}
          <a className="footer-credit" href="https://claudia.gallery/" target="_blank" rel="noopener">{t.hero.credit}</a>
        </span>
        <span className="flex flex-wrap gap-x-5 gap-y-2">
          <a href={withBase('/api/download-plugin')} className="link">{t.common.getWoo}</a>
          <a href={withBase('/api/download-prestashop')} className="link">{t.common.getPresta}</a>
        </span>
      </div>
    </footer>
  );
}

const FLAP_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
const FLAP_DIGITS = '0123456789';
const FLAP_TICK_MS = 70;

/** Split-flap board. On load every tile runs through the alphabet in order and
 *  drops onto its letter, left to right, like a departures board updating. */
function Flaps({ text, className = '' }: { text: string; className?: string }) {
  const still = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  const letters = text.replace(/ /g, '').length;
  const lastTick = 6 + (letters - 1) * 2;
  const [tick, setTick] = useState(still ? lastTick : 0);

  useEffect(() => {
    if (tick >= lastTick) return;
    const id = window.setTimeout(() => setTick(n => n + 1), FLAP_TICK_MS);
    return () => window.clearTimeout(id);
  }, [tick, lastTick]);

  let index = 0;
  return (
    <div className={`flaps ${className}`} role="img" aria-label={text}>
      {text.split(' ').map((w, i) => (
        <React.Fragment key={i}>
          {i > 0 && <span className="flap-slash" aria-hidden="true">/</span>}
          <span className="flap-word" aria-hidden="true">
            {w.split('').map((ch, j) => {
              const remaining = Math.max(0, 6 + index++ * 2 - tick); // ticks until this tile lands
              const set = FLAP_DIGITS.includes(ch) ? FLAP_DIGITS : FLAP_ALPHABET; // a score runs through digits
              const at = set.indexOf(ch);
              const shown = remaining && at >= 0 ? set[(at - remaining + set.length * 20) % set.length] : ch;
              return (
                <span className="flap" key={j}>
                  <span key={shown + remaining} className={`flap-ch ${remaining ? 'is-flipping' : still ? '' : 'is-landed'}`}>{shown}</span>
                </span>
              );
            })}
          </span>
        </React.Fragment>
      ))}
    </div>
  );
}

function IdleView({ url, setUrl, onStart, error }: { url: string; setUrl: (s: string) => void; onStart: (e: FormEvent) => void; error: AuditErrorKind | null }) {
  const { t, lang } = useT();
  const checks = useReveal<HTMLElement>();
  return (
    <div className="view">
      {/* Hero */}
      <section className="hero">
        <div className="hero-bg" style={{ backgroundImage: `url(${heroImage})` }} aria-hidden="true" />
        <Flaps text="AGENT READY" />
        <p className="label mt-8 md:mt-11 mb-3"><span className="tag tag-clay mr-2">WooCommerce</span><span className="inline-block">{t.hero.kicker}</span></p>
        <h1 className="display display-md hero-title mb-5">{t.hero.title}</h1>
        <div className="max-w-[620px]">
          <p className="lead hero-lead mb-8">
            {t.hero.leadA}<span className="hi whitespace-nowrap">{t.hero.leadHi}</span>{t.hero.leadB}
          </p>

          <form onSubmit={onStart}>
            <label htmlFor="store-url" className="label block mb-2">{t.hero.urlLabel}</label>
            <div className="flex flex-col sm:flex-row gap-2">
              <input id="store-url" type="text" inputMode="url" autoComplete="url" autoCapitalize="none" spellCheck={false} required
                placeholder={t.hero.placeholder} value={url} onChange={e => setUrl(e.target.value)}
                aria-invalid={error ? true : undefined} aria-describedby={error ? 'audit-error' : undefined}
                className="field flex-1 min-w-0" />
              <button type="submit" className="btn btn-primary sm:min-h-[54px] sm:px-7">{t.hero.start} <span aria-hidden="true">→</span></button>
            </div>
            {error && (
              <div id="audit-error" role="alert" className="notice mt-3">
                <p className="label mb-1" style={{ color: 'var(--clay2)' }}>{t.errors.title}</p>
                <p className="small m-0" style={{ color: 'var(--ink)' }}>{t.errors[error]}</p>
              </div>
            )}
          </form>
          <p className="small mt-5 mb-0">
            <span style={{ color: 'var(--ink)' }}>{t.hero.pluginLine}</span>{' '}
            <a href={withBase('/api/download-plugin')} className="link">WooCommerce</a>{' · '}
            <a href={withBase('/api/download-prestashop')} className="link">PrestaShop</a>
          </p>
          <p className="small mt-2 mb-0" style={{ color: 'var(--ink3)' }}>{t.hero.anyStore}</p>
        </div>
      </section>

      {/* The rubric: six checks, in the order an agent needs them */}
      <section ref={checks.ref} className={`sec reveal${checks.shown ? ' is-in' : ''}`}>
        <SectionHead title={t.checksSection.title} />
        <ol className="rows list-none m-0 p-0">
          {baseChecks.map((c, i) => {
            const copy = checkCopy(lang, c.id);
            return (
              <li className="row" key={c.id} style={{ '--i': i } as React.CSSProperties}>
                <span className="row-num" aria-hidden="true">{i + 1}</span>
                <h3 className="m-0 text-[17px] leading-snug font-bold text-ink">{copy.name}</h3>
                <p className="body m-0 col-start-2 lg:col-start-auto">{copy.description}</p>
              </li>
            );
          })}
        </ol>
      </section>

      {/* The plugin */}
      <section className="sec chrome-band">
        <SectionHead title={t.features.title} />
        <div className="cells cells-3">
          {t.features.items.map(f => (
            <div className="cell" key={f.title}>
              <h3 className="display display-sm mb-3">{f.title}</h3>
              <p className="body m-0">{f.desc}</p>
            </div>
          ))}
        </div>
        <div className="mt-8 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(0,340px)] gap-8 items-start">
          <div>
            <Downloads />
            <p className="small mt-4 mb-0">{t.features.note}</p>
          </div>
          {/* Done-for-you setup: offered on the side, not in the way of the free download. */}
          <aside className="setup-aside">
            <p className="label label-clay m-0 mb-2">{t.features.setupTitle}</p>
            <p className="small m-0">{t.features.setupBody}</p>
            {SETUP_CONTACT && <a href={SETUP_CONTACT} className="link inline-block mt-3">{t.features.setupCta} →</a>}
          </aside>
        </div>
        <div className="mt-14 grid grid-cols-1 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] gap-8 lg:gap-12 items-start">
          <div>
            <h3 className="display display-sm mb-3">{t.features.trafficTitle}</h3>
            <p className="body m-0">{t.features.trafficBody}</p>
          </div>
          <AgentTraffic />
        </div>
      </section>
    </div>
  );
}

function ScanningView({ url, step }: { url: string; step: number }) {
  const { t } = useT();
  return (
    <div className="view pt-12 md:pt-20 max-w-[820px]">
      <h1 className="display display-xl mb-12">{t.scan.title}</h1>
      <div className="detect px-4 py-4 mb-8">
        <DetectLabel name={t.scan.target} />
        <span className="code text-[15px] sm:text-[17px] block truncate">{url}</span>
      </div>
      <Dashes total={AUDIT_STEPS} on={step} running={step} className="dashes-fill mb-4" />
      <p className="label min-h-[2.4em]" style={{ color: 'var(--ink)' }} role="status" aria-live="polite">{t.scan.steps[step] || t.scan.steps[0]}</p>
    </div>
  );
}

/** The storefront could not be read: say so plainly instead of showing a score that measures nothing. */
function UnreadView({ result, onReset }: { result: AuditResult; onReset: () => void }) {
  const { t } = useT();
  const copy = result.botBlocked ? t.results.unread.blocked : t.results.unread.unreachable;
  return (
    <div className="view pt-12 md:pt-20 max-w-[820px]">
      <p className="label mb-4"><span className="label-clay">{t.results.unread.label}</span>&nbsp;&nbsp;<span className="code normal-case tracking-normal">{normalizeDomain(result.url)}</span></p>
      <h1 className="display display-lg mb-6">{copy.title}</h1>
      <p className="lead mb-8" style={{ color: 'var(--ink2)' }}>{copy.body}</p>
      <button type="button" onClick={onReset} className="btn btn-primary">{t.nav.newAudit}</button>
    </div>
  );
}

function ResultsView({ result, onCertify }: { result: AuditResult; onCertify: () => void }) {
  const { t, lang } = useT();
  const [shared, setShared] = useState(false);
  const domain = normalizeDomain(result.url);
  const shareReport = () => {
    const link = `${absUrl('/')}?audit=${encodeURIComponent(domain)}`;
    navigator.clipboard?.writeText(link);
    setShared(true);
    setTimeout(() => setShared(false), 2000);
  };
  const score = result.totalScore;
  const level = score >= 85 ? 'gold' : score >= 60 ? 'blue' : 'critical';
  const verdict = diagnose(result.checks, score);
  const presta = result.platform === 'PrestaShop';
  // Under the headline, name the checks: what is missing, what is half done, what already works.
  const things = (list: AuditCheck[]) => {
    const names = list.map(c => checkCopy(lang, c.id).thing);
    return names.length > 1 ? names.slice(0, -1).join(', ') + t.results.summary.and + names[names.length - 1] : names[0];
  };
  const byLoss = [...result.checks].sort((a, b) => (b.maxScore - b.score) - (a.maxScore - a.score));
  const missing = byLoss.filter(c => c.score === 0);
  const partial = byLoss.filter(c => c.score > 0 && c.score < c.maxScore);
  const working = result.checks.filter(c => c.score >= c.maxScore);
  const lead = verdict === 'locked' ? t.results.lockedLead : verdict === 'invisible' ? t.results.invisibleLead : '';
  const summary = verdict === 'ready' ? t.results.sublineGold : lead + [
    missing.length ? t.results.summary.missing + things(missing) + '.' : '',
    partial.length ? t.results.summary.partial + things(partial) + '.' : '',
    working.length ? t.results.summary.working + things(working) + '.' : '',
  ].filter(Boolean).join(' ');

  return (
    <div className="view">
      {/* Platform strip */}
      <div className="flex flex-wrap items-end justify-between gap-x-8 gap-y-3 pt-8 pb-5 border-b border-line">
        <div className="min-w-0">
          <p className="label label-dim m-0 mb-1">{t.results.platform}</p>
          <p className="display display-sm m-0">{result.platform}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <span className="code text-[13px] mr-2">{domain}</span>
          {result.pluginDetected
            ? <span className="tag tag-pass">{t.results.pluginActive}</span>
            : (result.isWooCommerce || presta) && <span className="tag">{t.results.compatible}</span>}
        </div>
      </div>

      {/* Score */}
      <section className="grid grid-cols-1 lg:grid-cols-[auto_minmax(0,1fr)] gap-10 lg:gap-16 pt-14 lg:pt-16 items-center">
        <div className="detect w-full sm:w-[340px] px-6 pt-5 pb-6">
          <DetectLabel name={t.results.scoreLabel} />
          <div className="flex items-end gap-3 mt-2">
            <Flaps text={String(score)} className="flaps-score" />
            <span className="label whitespace-nowrap pb-1">/ 100</span>
          </div>
          <Dashes total={20} on={Math.round(score / 5)} className="dashes-fill dashes-tight mt-5" />
        </div>
        <div className="min-w-0">
          <h1 className="display display-lg mb-5">{t.results.headline[verdict]}</h1>
          <p className="lead max-w-[640px] mb-7" style={{ color: 'var(--ink2)' }}>{summary}</p>
          <div className="flex flex-wrap items-center gap-2">
            <a href={withBase(presta ? '/api/download-prestashop' : '/api/download-plugin')} className="btn btn-primary">{presta ? t.common.getPresta : t.common.getWoo}</a>
            <button type="button" onClick={onCertify} className="btn">{level === 'gold' ? t.results.viewBadge : t.results.previewBadge}</button>
            <button type="button" onClick={shareReport} className="btn">{shared ? t.results.linkCopied : t.results.share}</button>
          </div>
        </div>
      </section>

      {/* Edge firewall finding — a store can't be agent-ready if bots get challenged */}
      {result.botBlocked && (
        <div className="notice mt-12">
          <h2 className="label m-0 mb-2" style={{ color: 'var(--clay2)' }}>{t.results.blockedTitle}</h2>
          <p className="small m-0 max-w-[860px]">{t.results.blockedBody}</p>
        </div>
      )}

      {/* 01 — what agents hit */}
      <ChecksList checks={result.checks} />

      {/* The fix */}
      <section className="sec chrome-band">
        <SectionHead title={t.results.fixEyebrow} />
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-16 items-start">
          <div>
            <h3 className="display display-md mb-5">{t.results.fixTitle}</h3>
            <p className="body mb-7">{t.results.fixBody}</p>
            <Downloads first={presta ? 'presta' : 'woo'} />
          </div>
          <PluginShots />
        </div>
      </section>

      {/* 03 — plans */}
      <section className="sec">
        <SectionHead title={t.results.plansEyebrow} />
        <p className="display display-md mb-9 max-w-[900px]">{t.results.plansTitle}</p>
        <Pricing onSelectPro={onCertify} />
      </section>
    </div>
  );
}

function ChecksList({ checks }: { checks: AuditCheck[] }) {
  const { t, lang } = useT();
  const failing = checks.filter(c => c.score < c.maxScore).sort((a, b) => (b.maxScore - b.score) - (a.maxScore - a.score));
  const passing = checks.filter(c => c.score >= c.maxScore);

  const row = (c: AuditCheck) => {
    const copy = checkCopy(lang, c.id);
    const ok = c.score >= c.maxScore;
    const status = ok ? 'pass' : c.score > 0 ? 'partial' : 'fail';
    return (
      <div key={c.id} className="grid grid-cols-[minmax(0,1fr)_auto] lg:grid-cols-[110px_minmax(0,1fr)_230px] gap-x-6 gap-y-2 py-5 border-b border-line items-start">
        <div className="order-2 lg:order-none justify-self-end lg:justify-self-start">
          <span className={`tag ${ok ? 'tag-pass' : status === 'fail' ? 'tag-fail' : 'tag-clay'}`}>{t.results[status]}</span>
        </div>
        <div className="order-1 lg:order-none min-w-0">
          <h3 className="m-0 text-[17px] leading-snug font-bold text-ink">{copy.name}</h3>
          {ok
            ? <p className="small m-0 mt-1" style={{ color: 'var(--ink3)' }}>{copy.description}</p>
            : <>
                <p className="body m-0 mt-1">{copy.flaw.charAt(0).toUpperCase() + copy.flaw.slice(1)}.</p>
                <p className="small m-0 mt-2"><span className="label label-clay mr-2">{t.results.fixLabel}</span>{copy.howToFix}</p>
              </>}
        </div>
        <div className="order-3 lg:order-none col-span-2 lg:col-span-1 lg:text-right">
          <span className="font-mono text-[11.5px] text-ink">{copy.short}</span>
          <Dashes total={10} on={Math.round((c.score / c.maxScore) * 10)} className="dashes-fill dashes-tight mt-2 lg:ml-auto lg:max-w-[230px]" />
        </div>
      </div>
    );
  };

  return (
    <section className="sec">
      <SectionHead title={t.results.gapsTitle(failing.length)} />
      <div className="border-t border-line">
        {failing.map(row)}
      </div>
      {passing.length > 0 && (
        <>
          <p className="label label-dim mt-9 mb-3">{t.results.solid}</p>
          <div className="border-t border-line">{passing.map(row)}</div>
        </>
      )}
    </section>
  );
}
