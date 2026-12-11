import clsx from 'clsx';
import Link from '@docusaurus/Link';
import useDocusaurusContext from '@docusaurus/useDocusaurusContext';
import Layout from '@theme/Layout';

const FEATURES = [
  {
    title: '零强制依赖',
    desc: '只用 PDO，不装 Composer，删掉 vendor 照样跑。一个 index.php 就是全部入口。',
  },
  {
    title: '三层数据库',
    desc: 'Connection 管连接与事务，Query 管构造，Model 管业务。值全部走预处理，字段走白名单。',
  },
  {
    title: '模型特性齐全',
    desc: '获取器、修改器、搜索器、字段映射、自动时间戳、软删除、模型事件、查询范围、数据集、JSON 字段、延迟写入。',
  },
  {
    title: '关联查询',
    desc: 'hasOne / hasMany / belongsTo / belongsToMany，支持预载 with() 与 withCount()，不再手写 JOIN。',
  },
  {
    title: '请求响应验证',
    desc: 'Request 支持点语法与参数合并，Response 统一 JSON 与跳转，Validate 支持场景、批量、闭包。',
  },
  {
    title: '权限控制',
    desc: '登录态、用户组权限、CSRF token、IP 限制、资源归属，配置即用，也可直接读库。',
  },
];

const SNIPPET = `class Article extends Model {

    protected $table = 'article';

    // 获取器：$m->status 直接输出文字
    public function getStatusAttr($value){
        return $value ? '已发布' : '草稿';
    }

    // 关联：$m->user->nickname
    public function user(){
        return $this->belongsTo('User', 'user_id');
    }
}`;

function HomepageHeader() {
  const { siteConfig } = useDocusaurusContext();
  return (
    <header className={clsx('hero hero--pg')}>
      <div className="container">
        <h1 className="hero__title">{siteConfig.title} 2.0</h1>
        <p className="hero__subtitle">{siteConfig.tagline}</p>
        <div style={{ marginTop: '1.8rem' }}>
          <Link
            className="button button--secondary button--lg"
            to="/docs/getting-started/install"
            style={{ marginRight: '0.8rem' }}
          >
            五分钟上手
          </Link>
          <Link
            className="button button--outline button--lg"
            to="/docs/reference/query"
            style={{ color: '#fff', borderColor: 'rgba(255,255,255,.5)' }}
          >
            查询构造器 API
          </Link>
        </div>
      </div>
    </header>
  );
}

export default function Home() {
  return (
    <Layout
      title="FastPHP 2.0 文档"
      description="轻快的实力派 · 零依赖 PHP MVC 框架"
    >
      <HomepageHeader />
      <main className="container">
        <div className="pg-cards">
          {FEATURES.map((f) => (
            <div className="pg-card" key={f.title}>
              <h3>{f.title}</h3>
              <p>{f.desc}</p>
            </div>
          ))}
        </div>

        <div
          style={{
            display: 'grid',
            gridTemplateColumns: 'repeat(auto-fit, minmax(280px, 1fr))',
            gap: '1.5rem',
            alignItems: 'start',
            marginBottom: '3rem',
          }}
        >
          <div>
            <h2>从一个模型开始</h2>
            <p>
              控制器、模型、验证器的类名都等于文件名，不带后缀。模型继承 <code>Model</code>，
              就能用上获取器、关联、软删除这些能力。
            </p>
            <p>
              详细说明见 <Link to="/docs/basics/model">模型 Model</Link>。
            </p>
          </div>
          <pre>
            <code>{SNIPPET}</code>
          </pre>
        </div>
      </main>
    </Layout>
  );
}