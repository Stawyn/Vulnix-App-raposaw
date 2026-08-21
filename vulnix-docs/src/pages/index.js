import React, { useEffect, useRef, useState } from 'react';
import Link from '@docusaurus/Link';
import Layout from '@theme/Layout';
import styles from './index.module.css';

/* ── REVEAL ON SCROLL ─────────────────────────────────────────── */
function useReveal() {
  useEffect(() => {
    const els = document.querySelectorAll('[data-reveal]');
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) {
          e.target.classList.add(styles.in);
          io.unobserve(e.target);
        }
      });
    }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });
    els.forEach((el) => io.observe(el));
    return () => io.disconnect();
  }, []);
}

/* ── COUNT-UP COUNTER ─────────────────────────────────────────── */
function Counter({ to, suffix = '', decimals = 0, duration = 1800 }) {
  const ref = useRef(null);
  const [val, setVal] = useState(0);
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    let started = false;
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting && !started) {
          started = true;
          const start = performance.now();
          const step = (t) => {
            const p = Math.min(1, (t - start) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            setVal(to * eased);
            if (p < 1) requestAnimationFrame(step);
            else setVal(to);
          };
          requestAnimationFrame(step);
          io.unobserve(el);
        }
      });
    }, { threshold: 0.3 });
    io.observe(el);
    return () => io.disconnect();
  }, [to, duration]);
  const fmt = decimals > 0
    ? val.toFixed(decimals).replace('.', ',')
    : Math.round(val).toLocaleString('pt-BR');
  return (
    <span ref={ref} className={styles.statValue}>
      {fmt}<span className={styles.statSuffix}>{suffix}</span>
    </span>
  );
}

/* ── SPARKLINE SVG ────────────────────────────────────────────── */
function Spark({ color = '#E53E3E', seed = 1 }) {
  const ref = useRef(null);
  useEffect(() => {
    const path = ref.current;
    if (!path) return;
    const len = path.getTotalLength();
    path.style.strokeDasharray = len;
    path.style.strokeDashoffset = len;
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) {
          path.style.transition = 'stroke-dashoffset 1.6s ease-out';
          path.style.strokeDashoffset = 0;
          io.unobserve(path);
        }
      });
    }, { threshold: 0.3 });
    io.observe(path);
    return () => io.disconnect();
  }, []);
  const r = (i) => { const s = Math.sin(seed * 9.99 + i * 1.31) * 10000; return s - Math.floor(s); };
  const w = 160, h = 28, n = 16;
  const pts = Array.from({ length: n }, (_, i) => [(i / (n - 1)) * w, h - (0.25 + r(i) * 0.7) * h]);
  const d = pts.map((p, i) => (i === 0 ? `M${p[0]},${p[1]}` : `L${p[0]},${p[1]}`)).join(' ');
  return (
    <svg viewBox={`0 0 ${w} ${h}`} className={styles.spark} preserveAspectRatio="none">
      <defs>
        <linearGradient id={`sg${seed}`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor={color} stopOpacity="0.35" />
          <stop offset="1" stopColor={color} stopOpacity="0" />
        </linearGradient>
      </defs>
      <path d={`${d} L${w},${h} L0,${h} Z`} fill={`url(#sg${seed})`} opacity="0.7" />
      <path ref={ref} d={d} fill="none" stroke={color} strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

/* ── ANIMATED TERMINAL ────────────────────────────────────────── */
const TERM = [
  { t: '$ vulnix scan --profile=full empresa.com.br', d: 0,    c: 'cmd'    },
  { t: '',                                             d: 350,  c: 'blank'  },
  { t: '> Resolvendo alvos...',                        d: 700,  c: 'info'   },
  { t: '> Iniciando análise de portas',                d: 1250, c: 'info'   },
  { t: '',                                             d: 1500, c: 'blank'  },
  { t: '  22/tcp    OPEN   SSH OpenSSH 8.9',           d: 1900, c: 'open'   },
  { t: '  80/tcp    OPEN   HTTP Apache 2.4',           d: 2350, c: 'open'   },
  { t: '  443/tcp   OPEN   HTTPS Apache 2.4',          d: 2750, c: 'open'   },
  { t: '  3306/tcp  OPEN   MySQL 8.0  ⚠ exposto',     d: 3200, c: 'warn'   },
  { t: '  8080/tcp  OPEN   Tomcat 9.0 ⚠ sem HTTPS',   d: 3700, c: 'warn'   },
  { t: '',                                             d: 4100, c: 'blank'  },
  { t: '✓ 5 portas · 2 alertas · severidade HIGH',    d: 4500, c: 'result' },
];

function Terminal() {
  const ref = useRef(null);
  useEffect(() => {
    let cancel = false;
    let timers = [];
    const run = () => {
      const el = ref.current;
      if (!el || cancel) return;
      el.innerHTML = '';
      TERM.forEach(({ t, d, c }, i) => {
        const to = setTimeout(() => {
          if (cancel) return;
          const line = document.createElement('div');
          line.className = `${styles.termLine} ${styles[`tl_${c}`] || ''}`;
          const num = document.createElement('span');
          num.className = styles.termNum;
          num.textContent = String(i + 1).padStart(2, '0');
          const txt = document.createElement('span');
          txt.textContent = t || ' ';
          line.appendChild(num);
          line.appendChild(txt);
          el.appendChild(line);
        }, d);
        timers.push(to);
      });
      const restart = setTimeout(run, 8500);
      timers.push(restart);
    };
    run();
    return () => { cancel = true; timers.forEach(clearTimeout); };
  }, []);
  return (
    <div className={styles.terminal} aria-hidden="true">
      <div className={styles.termBar}>
        <span className={styles.termDot} style={{ background: '#ff5f57' }} />
        <span className={styles.termDot} style={{ background: '#febc2e' }} />
        <span className={styles.termDot} style={{ background: '#28c840' }} />
        <span className={styles.termTitle}>vulnix — scan/full</span>
      </div>
      <div className={styles.termBody} ref={ref} />
    </div>
  );
}

/* ── ANIMATED BAR CHART ───────────────────────────────────────── */
const BARS = [
  { name: 'Critical', v: 3,  max: 12, color: 'linear-gradient(90deg,#DC2626,#EF4444)' },
  { name: 'High',     v: 7,  max: 12, color: 'linear-gradient(90deg,#EA580C,#F97316)' },
  { name: 'Medium',   v: 11, max: 12, color: 'linear-gradient(90deg,#D97706,#F59E0B)' },
  { name: 'Low',      v: 5,  max: 12, color: 'linear-gradient(90deg,#2563EB,#3B82F6)' },
  { name: 'Info',     v: 9,  max: 12, color: 'linear-gradient(90deg,#475569,#64748B)' },
];

function BarChart() {
  const ref = useRef(null);
  const [active, setActive] = useState(false);
  useEffect(() => {
    const wrap = ref.current;
    if (!wrap) return;
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => { if (e.isIntersecting) { setActive(true); io.disconnect(); } });
    }, { threshold: 0.3 });
    io.observe(wrap);
    return () => io.disconnect();
  }, []);
  const total = BARS.reduce((s, b) => s + b.v, 0);
  return (
    <div className={styles.chartCard} ref={ref}>
      <div className={styles.chartCardHead}>
        <h4 className={styles.chartCardTitle}>Distribuição de severidade</h4>
        <span className={styles.chartCardTotal}>{total} achados</span>
      </div>
      <div className={styles.barList}>
        {BARS.map((b, i) => (
          <div className={styles.barRow} key={b.name}>
            <span className={styles.barName}>{b.name}</span>
            <span className={styles.barTrack}>
              <span
                className={styles.barFill}
                style={{
                  background: b.color,
                  width: active ? `${(b.v / b.max) * 100}%` : '0%',
                  transitionDelay: `${i * 120}ms`,
                }}
              />
            </span>
            <span className={styles.barVal}>{b.v}</span>
          </div>
        ))}
      </div>
    </div>
  );
}

/* ── ANIMATED STEPS LINE ──────────────────────────────────────── */
function StepsLine() {
  const ref = useRef(null);
  useEffect(() => {
    const path = ref.current;
    if (!path) return;
    const len = path.getTotalLength();
    path.style.strokeDasharray = len;
    path.style.strokeDashoffset = len;
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) {
          path.style.transition = 'stroke-dashoffset 2s ease-out';
          path.style.strokeDashoffset = 0;
          io.unobserve(path);
        }
      });
    }, { threshold: 0.3 });
    io.observe(path);
    return () => io.disconnect();
  }, []);
  return (
    <svg className={styles.stepsLine} viewBox="0 0 1000 4" preserveAspectRatio="none">
      <defs>
        <linearGradient id="stepsGrad" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="#E53E3E" />
          <stop offset="1" stopColor="#805AD5" />
        </linearGradient>
      </defs>
      <path ref={ref} d="M22,2 L978,2" stroke="url(#stepsGrad)" strokeWidth="2" strokeDasharray="4 4" fill="none" />
    </svg>
  );
}

/* ── MARQUEE ──────────────────────────────────────────────────── */
const MARQUEE_ITEMS = [
  'SSH','HTTP','HTTPS','MySQL','PostgreSQL','Redis','MongoDB',
  'SMB','RDP','FTP','SMTP','DNS','Kubernetes','Docker','Jenkins',
  'Tomcat','Apache','Nginx','IIS','ElasticSearch',
];

/* ── PROFILES DATA ────────────────────────────────────────────── */
const PROFILES = [
  { icon: 'Q', name: 'Quick Scan',   desc: 'Portas mais comuns. Resultado em menos de 3 minutos.', time: '~2 min',  ports: 'top 1000'  },
  { icon: 'F', name: 'Full Scan',    desc: 'Todas as 65k portas TCP, serviços, versões e OS.',      time: '~25 min', ports: '65535'     },
  { icon: 'L', name: 'Light Scan',   desc: 'Levantamento rápido. Ideal para varrer muitos alvos.',  time: '~1 min',  ports: 'top 100'   },
  { icon: 'M', name: 'Medium Scan',  desc: 'Equilíbrio entre velocidade e profundidade.',           time: '~7 min',  ports: 'top 5k'    },
  { icon: 'D', name: 'Deep Scan',    desc: 'Análise avançada com fingerprinting completo.',          time: '~40 min', ports: 'all + OS'  },
  { icon: 'S', name: 'Stealth Scan', desc: 'Análise discreta, menor chance de detecção.',           time: '~15 min', ports: 'SYN/half'  },
];

/* ── DISCOVERY ROWS ───────────────────────────────────────────── */
const DISC_ROWS = [
  ['├──', 'www.empresa.com.br',     'site principal',   'ok'  ],
  ['├──', 'api.empresa.com.br',     'API de produção',  'ok'  ],
  ['├──', 'admin.empresa.com.br',   'painel interno',   'warn'],
  ['├──', 'staging.empresa.com.br', 'homologação',      'warn'],
  ['├──', 'dev.empresa.com.br',     'desenvolvimento',  'warn'],
  ['├──', 'mail.empresa.com.br',    'servidor de e-mail','ok' ],
  ['└──', 'vpn.empresa.com.br',     'gateway VPN',      'ok'  ],
];

/* ── MAIN PAGE ────────────────────────────────────────────────── */
export default function Home() {
  useReveal();
  return (
    <Layout
      title="Vulnix — Advanced Security Scanner"
      description="Scanner de vulnerabilidades para Windows. Sem Docker. Sem servidores. Descompacte e use."
    >

      {/* ── HERO ─────────────────────────────────────────────── */}
      <section className={styles.hero}>
        <div className={styles.heroLeft}>
          <div className={`${styles.eyebrow} ${styles.reveal}`} data-reveal>
            <span className={styles.eyebrowDot} />
            <span className={styles.eyebrowTag}>v1.0</span>
            <span>disponível para Windows</span>
          </div>
          <h1 className={`${styles.heroTitle} ${styles.reveal} ${styles.d1}`} data-reveal>
            Descubra as brechas
            <span className={styles.heroAccent}>antes que os invasores.</span>
          </h1>
          <p className={`${styles.heroSub} ${styles.reveal} ${styles.d2}`} data-reveal>
            Scanner de vulnerabilidades que roda direto no Windows.
            Sem configuração, sem servidor, sem complicação.
          </p>
          <div className={`${styles.heroCta} ${styles.reveal} ${styles.d3}`} data-reveal>
            <Link className={styles.btnPrimary} to="/inicio/primeiros-passos">
              Começar agora <span className={styles.arrow}>→</span>
            </Link>
            <Link className={styles.btnGhost} to="/inicio/como-funciona">
              Como funciona
            </Link>
          </div>
        </div>
        <div className={`${styles.heroRight} ${styles.reveal} ${styles.d2}`} data-reveal>
          <Terminal />
        </div>
      </section>

      {/* ── STATS ────────────────────────────────────────────── */}
      <section className={styles.stats}>
        <div className={styles.statsGrid}>
          {[
            { label: 'CVEs no banco',        to: 284530, color: '#E53E3E', seed: 1 },
            { label: 'Tempo médio full scan', to: 25, suffix: ' min', color: '#FB923C', seed: 2 },
            { label: 'Perfis de scan',        to: 6, color: '#805AD5', seed: 3 },
            { label: 'Taxa de falsos positivos', to: 0.3, suffix: '%', decimals: 1, color: '#4ADE80', seed: 4 },
          ].map((s, i) => (
            <div className={`${styles.stat} ${styles.reveal}`} data-reveal key={s.label}
                 style={{ '--delay': `${i * 80}ms` }}>
              <div className={styles.statLabel}>{s.label}</div>
              <Counter to={s.to} suffix={s.suffix || ''} decimals={s.decimals || 0} />
              <Spark color={s.color} seed={s.seed} />
            </div>
          ))}
        </div>
      </section>

      {/* ── MARQUEE ──────────────────────────────────────────── */}
      <div className={styles.marquee} aria-hidden="true">
        <div className={styles.marqueeTrack}>
          {[...MARQUEE_ITEMS, ...MARQUEE_ITEMS].map((it, i) => (
            <span className={styles.marqueeItem} key={i}>{it}</span>
          ))}
        </div>
      </div>

      {/* ── STEPS ────────────────────────────────────────────── */}
      <section className={styles.section} id="como">
        <div className={`${styles.reveal}`} data-reveal>
          <div className={styles.tag}>Fluxo</div>
          <h2 className={styles.title}>
            Três passos e você tem um{' '}
            <span className={styles.alt}>diagnóstico completo.</span>
          </h2>
          <p className={styles.subtitle}>
            Sem aprender ferramentas obscuras. Você roda, o Vulnix interpreta.
          </p>
        </div>
        <div className={styles.stepsWrap}>
          <StepsLine />
          <div className={styles.steps}>
            {[
              { n: '01', title: 'Adicione um alvo',    body: 'Um IP ou domínio que você quer analisar — seu servidor, sua empresa, qualquer ativo com autorização para testar.' },
              { n: '02', title: 'Escolha o perfil',    body: 'Quick para checar rápido, Full para não deixar nada passar, Deep para auditorias formais. Seis perfis, cada um com um propósito.' },
              { n: '03', title: 'Leia os resultados',  body: 'Portas abertas, serviços expostos, sistema operacional, alertas por severidade. Tudo organizado no painel.' },
            ].map((s, i) => (
              <div className={`${styles.step} ${styles.reveal}`} data-reveal
                   style={{ '--delay': `${i * 160}ms` }} key={s.n}>
                <div className={styles.stepNum}>{s.n}</div>
                <h3>{s.title}</h3>
                <p>{s.body}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* ── CHART ────────────────────────────────────────────── */}
      <section className={styles.chartSection}>
        <div className={styles.chartInner}>
          <div className={`${styles.chartText} ${styles.reveal}`} data-reveal>
            <div className={styles.tag}>Resultado</div>
            <h2 className={styles.title}>
              O que aparece em um{' '}
              <span className={styles.alt}>scan típico.</span>
            </h2>
            <p className={styles.subtitle} style={{ marginBottom: 28 }}>
              Cada vulnerabilidade encontrada é classificada por severidade segundo o padrão CVSS — do informativo ao crítico. Você prioriza pelo que importa.
            </p>
            <ul className={styles.sevList}>
              <li><b>Critical</b> · exploração remota imediata</li>
              <li><b>High</b> · risco significativo de comprometimento</li>
              <li><b>Medium</b> · exposição de dados ou DoS</li>
              <li><b>Low / Info</b> · hardening recomendado</li>
            </ul>
          </div>
          <div className={`${styles.reveal} ${styles.d2}`} data-reveal>
            <BarChart />
          </div>
        </div>
      </section>

      {/* ── PROFILES ─────────────────────────────────────────── */}
      <section className={styles.section} id="perfis">
        <div className={`${styles.reveal}`} data-reveal style={{ textAlign: 'center' }}>
          <div className={styles.tag}>Análise</div>
          <h2 className={styles.title}>
            Seis perfis.{' '}
            <span className={styles.alt}>Um para cada situação.</span>
          </h2>
          <p className={styles.subtitle} style={{ margin: '0 auto' }}>
            Cada alvo é diferente. Escolha a profundidade certa.
          </p>
        </div>
        <div className={styles.profiles}>
          {PROFILES.map((p, i) => (
            <div className={`${styles.pCard} ${styles.reveal}`} data-reveal
                 style={{ '--delay': `${(i % 3) * 80}ms` }} key={p.name}>
              <div className={styles.pIcon}>{p.icon}</div>
              <div className={styles.pName}>{p.name}</div>
              <p className={styles.pDesc}>{p.desc}</p>
              <div className={styles.pMeta}>
                <span><b>{p.time}</b> tempo</span>
                <span><b>{p.ports}</b></span>
              </div>
            </div>
          ))}
        </div>
        <div style={{ textAlign: 'center', marginTop: 36 }}>
          <Link className={styles.btnGhost} to="/referencia/perfis-de-scan">
            Ver todos os perfis →
          </Link>
        </div>
      </section>

      {/* ── DISCOVERY ────────────────────────────────────────── */}
      <section className={styles.section} id="discovery">
        <div className={styles.discovery}>
          <div className={`${styles.reveal}`} data-reveal>
            <div className={styles.tag}>Discovery</div>
            <h2 className={styles.title}>
              Mapeie tudo que existe{' '}
              <span className={styles.alt}>no seu domínio.</span>
            </h2>
            <p className={styles.subtitle}>
              Antes de analisar, você precisa saber o que existe. O Discovery encontra subdomínios e hosts associados a um domínio — incluindo ambientes esquecidos, APIs não documentadas e servidores de teste expostos.
            </p>
            <Link className={styles.btnGhost} to="/funcionalidades/discovery-de-ativos">
              Ver como funciona <span className={styles.arrow}>→</span>
            </Link>
          </div>
          <div className={`${styles.discoveryCard} ${styles.reveal} ${styles.d2}`} data-reveal>
            <div className={styles.discRoot}>empresa.com.br/</div>
            {DISC_ROWS.map((row, i) => (
              <div className={styles.discRow} key={i}>
                <span className={styles.discBranch}>{row[0]}</span>
                <span>
                  {row[1]}
                  <span className={styles.discMeta}> · {row[2]}</span>
                </span>
                <span className={row[3] === 'warn' ? styles.discWarn : styles.discOk}>
                  {row[3] === 'warn' ? '⚠ exposto' : '✓'}
                </span>
              </div>
            ))}
            <div className={styles.discTotal}>
              <span>7 ativos</span>
              <span className={styles.discAlert}>3 alertas</span>
            </div>
          </div>
        </div>
      </section>

      {/* ── PLANS ────────────────────────────────────────────── */}
      <section className={styles.section} id="planos">
        <div className={`${styles.reveal}`} data-reveal style={{ textAlign: 'center' }}>
          <div className={styles.tag}>Preços</div>
          <h2 className={styles.title}>Simples assim.</h2>
          <p className={styles.subtitle} style={{ margin: '0 auto 56px' }}>
            Sem contratos longos. Cancele quando quiser.
          </p>
        </div>
        <div className={styles.plans}>
          {[
            {
              name: 'Starter', price: 'R$ 199', per: '/mês', pop: false,
              desc: 'Para profissionais e pequenas equipes.',
              feats: ['Até 3 alvos','30 scans por mês','Todos os perfis','Discovery de ativos','Suporte por e-mail'],
              cta: 'Ver detalhes', href: '/produto/planos', primary: false,
            },
            {
              name: 'Professional', price: 'R$ 499', per: '/mês', pop: true,
              desc: 'Para equipes de segurança em crescimento.',
              feats: ['Até 15 alvos','Scans ilimitados','Tudo do Starter','Perfis avançados','Suporte prioritário'],
              cta: 'Ver detalhes', href: '/produto/planos', primary: true,
            },
            {
              name: 'Enterprise', price: 'Consulte', per: '', pop: false,
              desc: 'Para grandes organizações.',
              feats: ['Alvos ilimitados','API de integração','Relatórios personalizados','SLA garantido','Suporte dedicado'],
              cta: 'Falar com vendas', href: '/produto/planos', primary: false,
            },
          ].map((p, i) => (
            <div className={`${styles.plan} ${p.pop ? styles.planPop : ''} ${styles.reveal}`}
                 data-reveal style={{ '--delay': `${i * 80}ms` }} key={p.name}>
              {p.pop && <div className={styles.planBadge}>Mais popular</div>}
              <div className={styles.planName}>{p.name}</div>
              <div className={styles.planPrice}>
                {p.price}{p.per && <span className={styles.planPer}>{p.per}</span>}
              </div>
              <p className={styles.planDesc}>{p.desc}</p>
              <ul className={styles.planFeats}>
                {p.feats.map((f) => <li key={f}>{f}</li>)}
              </ul>
              <Link className={p.primary ? styles.btnPrimary : styles.btnGhost} to={p.href}>
                {p.cta}
              </Link>
            </div>
          ))}
        </div>
      </section>

    </Layout>
  );
}
