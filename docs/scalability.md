# Oqaba — Scalability & Partitioning Strategy

**Target:** 999M users, multi-vendor marketplace with MLM reward engine.

---

## 1. Database Partitioning

### 1.1 Users Table

| Strategy | Details |
|----------|---------|
| **Hash partitioning** | Partition by `user_id % 64` into 64 shards. Each shard holds ~15.6M users. |
| **Shard key** | `user_id` (primary key) — ensures even distribution. |
| **Replication** | Read replicas per shard for read-heavy workloads. |
| **Migration path** | Single MySQL 8.4 → read replica → shard when >50M users. |

### 1.2 Orders Table

| Strategy | Details |
|----------|---------|
| **Range partitioning** | Partition by `created_at` (monthly). Old partitions archived. |
| **Shard key** | `user_id` — co-locate orders with their owner. |
| **Indexing** | Composite index `(user_id, created_at DESC)`. |
| **Archive** | Orders >12 months moved to `orders_archive`. |

### 1.3 PayoutLedger / Rewards

| Strategy | Details |
|----------|---------|
| **Range partitioning** | Partition by `created_at` (monthly). |
| **Shard key** | `user_id` — co-locate with user. |
| **Aggregation** | Materialized view refreshed every 5 min. |

### 1.4 Products Table

| Strategy | Details |
|----------|---------|
| **No partitioning** | Bounded by vendor count (<10M). Single table + indexing. |
| **Caching** | Redis cache for hot products. TTL: 5 min. |
| **Search** | Offload to Meilisearch/Elasticsearch at scale. |

---

## 2. Caching Strategy

### 2.1 Redis Cache Layers

| Layer | What | TTL | Invalidation |
|-------|------|-----|--------------|
| **L1 — Settings** | All `settings` rows | 10 min | On admin update |
| **L2 — Catalog** | Categories, brands | 10 min | On CRUD |
| **L3 — Products** | Product list (paginated) | 5 min | On product update |
| **L4 — Sessions** | User sessions | 30 min | On logout |
| **L5 — Stats** | Referral stats, reward summaries | 5 min | On new reward |

### 2.2 Cache Invalidation

```php
Cache::forget('catalog.categories');
Cache::forget("product.{$id}");
Cache::forget('settings.all');
Cache::forget("referral.stats.{$userId}");
```

---

## 3. Queue & Job Processing

### 3.1 Reward Pipeline

```
Order Created → OrderObserver → ProcessReward job (queue: rewards)
    → Calculate reward → Credit balance → Record PayoutLedger → Update Reward
```

### 3.2 Queue Configuration

| Queue | Workers | Concurrency | Notes |
|-------|---------|-------------|-------|
| `default` | 4 | 10 | General jobs |
| `rewards` | 8 | 20 | Reward processing |
| `emails` | 2 | 5 | Transactional emails |
| `reports` | 2 | 5 | Batch reporting |

### 3.3 Retry & Backoff

```php
public int $tries = 3;
public function backoff(): array { return [1, 2, 4]; }
```

- Max retries: 3 (exponential backoff: 1s, 2s, 4s)
- Dead letter queue: Failed jobs logged + alerting.

### 3.4 Batch Processing

```php
User::where('balance', '>', 0)->cursor()->each(function ($user) {
    // Process reward
    DB::commit();
});
```

---

## 4. API Rate Limiting

| Endpoint Group | Limit | Window |
|----------------|-------|--------|
| Auth (login/register) | 10 req/min | Per IP |
| Products (public) | 60 req/min | Per IP |
| Cart/Checkout | 30 req/min | Per user |
| Rewards/Profile | 60 req/min | Per user |

---

## 5. Horizontal Scaling

### 5.1 Application Layer

- Stateless PHP-FPM behind Nginx load balancer.
- Session storage: Redis.
- Queue workers: Separate process pool (Supervisor).
- Auto-scaling: Scale based on CPU >70% or queue depth >100.

### 5.2 Database Layer

- Read replicas: 2-3 for read-heavy workloads.
- Connection pooling: ProxySQL.
- Query optimization: `EXPLAIN ANALYZE`, covering indexes, `SELECT` only needed columns.

### 5.3 CDN & Static Assets

- Product images via CDN.
- Static assets with long TTL + content hash.
- API responses cached at edge for public endpoints.

---

## 6. Monitoring & Alerting

| Metric | Threshold | Action |
|--------|-----------|--------|
| API p95 latency | >500ms | Alert + investigate |
| Queue depth (rewards) | >1000 | Scale workers |
| Redis memory | >80% | Alert + eviction policy |
| DB connection pool | >90% | Alert + scale replicas |
| Error rate | >1% | Alert + rollback |

---

## 7. Migration Path

| Phase | Users | Infrastructure |
|-------|-------|----------------|
| **Now** | <100K | Single MySQL, single Redis, 2 PHP-FPM workers |
| **Growth** | 100K–1M | +1 read replica, 4 workers, queue workers |
| **Scale** | 1M–10M | Sharding (64), CDN, Meilisearch, 8+ workers |
| **Hyper-scale** | 10M–999M | Full sharding, multi-region, K8s, auto-scaling |

---

## 8. Security at Scale

- Rate limiting on all endpoints (Redis-backed).
- CORS restricted to known origins.
- API versioning (`/api/v1`).
- Token rotation for Sanctum tokens (90-day expiry).
- Audit logging for all financial operations.