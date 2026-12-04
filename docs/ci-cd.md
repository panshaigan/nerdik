# CI/CD

Automated testing, image publishing, and (when a VPS is ready) remote deploy. For server setup and compose layout, see [deployment.md](deployment.md). For the full roadmap, see [deployment-plan.md](deployment-plan.md).

## Pipeline overview

```mermaid
flowchart LR
  PR[pull request] --> CI[ci.yml]
  Tag["push tag v*"] --> CI
  Tag --> CodeQL[codeql.yml]
  Tag --> DockerPush[docker.yml push GHCR]
  DockerPush --> GHCR["ghcr.io/owner/nerdik:sha + :semver"]
  DockerPush --> WaitCI[release.yml waits for CI]
  WaitCI --> GHRelease[GitHub Release]
  GHRelease --> Deploy[deploy.yml via workflow_run]
  Manual[workflow_dispatch] --> Deploy
  Deploy --> VPS[VPS make deploy]
  VPS --> Up["GET /up"]
```

| Workflow | File | When it runs |
|----------|------|----------------|
| CI | [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) | Every PR; also on `v*` tag push (release gate) |
| Docker | [`.github/workflows/docker.yml`](../.github/workflows/docker.yml) | `v*` tags only (build + push to GHCR) |
| Release | [`.github/workflows/release.yml`](../.github/workflows/release.yml) | After **Docker** succeeds on a `v*` tag; waits for green **CI**, then creates the GitHub Release |
| Deploy | [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) | After **Release** succeeds (`workflow_run`); also manual `workflow_dispatch`; production only |
| CodeQL | [`.github/workflows/codeql.yml`](../.github/workflows/codeql.yml) | `v*` tag push only; optional manual `workflow_dispatch` (not on PRs or ordinary pushes) |

> **Why `workflow_run` (not `release: published`)?** Creating a Release with `GITHUB_TOKEN` does not start other workflows on `release` events (GitHub’s recursion guard). Chaining `Docker → Release → Deploy` via `workflow_run` avoids that.

Current app version: [`VERSION`](../VERSION) (`1.0.4`). Release tags must match `v` + that semver (e.g. `v1.0.4`).

## Without a git remote yet

Workflows in [`.github/workflows/`](../.github/workflows/) run only after the project is pushed to **GitHub**. Until then:

- Run tests locally: `vendor/bin/sail artisan test --compact` (with Sail up).
- Build and push images manually: `GITHUB_OWNER=… ./scripts/docker-publish.sh` (requires `docker login ghcr.io`).

After you create the remote, open a PR to exercise CI. Publish a release image with a version tag (see below).

## CI (no VPS required)

**Job `test` (required to pass):**

- Builds and runs the same PostgreSQL image as production ([`docker/pgsql`](../docker/pgsql)) so Polish full-text search and migrations match prod.
- PHP 8.5, `composer install`, `npm ci && npm run build`, `php artisan migrate --force`, full test suite.
- `composer audit` for known dependency vulnerabilities.

**Job `compose` (required to pass):**

- Validates production and staging Docker Compose files merge correctly.

**Job `pint` (informational):**

- `vendor/bin/pint --test` with `continue-on-error: true` — visible on the run but does not block merges.

### Branch protection (recommended)

In GitHub → Settings → Branches, require the **Test** and **Compose** jobs from the CI workflow before merging to `main`.

## Releasing (tag → image → Release → deploy)

### One-command release (local)

**Prerequisites:**

- On branch `main` with a clean working tree
- Sail running (`make up`) for `make check`
- `curl` (used to poll the GitHub repo web UI after the tag is pushed)

```bash
make release                 # make check, then minor bump (default), push, tag, watch CI/CD + release
make release feature         # feature bump (1.10.x → 1.11.0)
make release major           # major bump (1.x.x → 2.0.0)
make release 1.12.5          # strict version
```

`make release` runs `make check` first, then bumps [`VERSION`](../VERSION), commits, pushes the branch and `v*` tag, then watches the GitHub website (no `gh` CLI):

1. Every **60s**, poll Actions for the release tag until **CI** and **Docker** succeed (fails fast on a red check)
2. Then every **30s**, poll `/releases/latest` until the published tag matches the release (e.g. `v1.10.14`)
3. Then every **30s**, poll Actions for a newer **Deploy** run until it succeeds (fails fast on a red Deploy)
4. Ends with a smoke check of `https://nerdik.app/up` via [`scripts/smoke-up.sh`](../scripts/smoke-up.sh): **60s** settle, then up to **3** attempts with **10s** between failures (override with `SMOKE_INITIAL_DELAY`, `SMOKE_ATTEMPTS`, `SMOKE_INTERVAL`)

Flags: `DRY_RUN=1` (plan only), `SKIP_WATCH=1` (push/tag without web polling), `SKIP_SMOKE=1` (skip final `/up` check).

After `make check` has already passed, publish without running it again:

```bash
make release-push            # minor bump, commit, push, tag (no make check)
make release-push feature
```

If that tag was already pushed and GitHub CI failed, fix the branch, then move the tag onto the current commit and push it again. This deletes the remote tag first so CI and Docker start a new run. It does not bump `VERSION`.

```bash
make release-repush          # retag the version in VERSION
make release-repush 1.10.24  # retag a specific release
```

### Manual release

1. Bump [`VERSION`](../VERSION) if needed and commit on `main`.
2. Tag and push:

```bash
git tag v1.0.4
git push origin v1.0.4
```

3. **CI** and **Docker** run on the tag. When Docker finishes successfully, **Release** waits for CI to pass, then creates the GitHub Release (notes + image refs).
4. **Deploy** starts automatically when **Release** succeeds (`workflow_run`; SSH → `IMAGE_TAG=<release-target-sha> ./scripts/vps-deploy.sh`, same pull+deploy path as `make deploy`). It resolves the image from the latest GitHub Release’s `targetCommitish` (the tagged commit Docker published), not from `main` tip — so an amend/rebase after tagging no longer points deploy at a missing GHCR digest. If the `production` environment has required reviewers, approve there.
5. Optional: redeploy a known tag/SHA via Actions → **Deploy** → Run workflow (e.g. `1.10.21` or the full git SHA), or on the VPS with `IMAGE_TAG=… make deploy`.

## Docker images (no VPS required)

On push of a semver tag `v*` (e.g. `v1.0.0`), the Docker workflow publishes:

```text
ghcr.io/<github-owner>/nerdik:<full-git-sha>
ghcr.io/<github-owner>/nerdik:1.0.0
ghcr.io/<github-owner>/nerdik:1.0
```

Commits and PRs do **not** publish images. Use a release tag when you want a new GHCR image.

### GHCR setup

1. Push a `v*` tag once; the workflow uses `GITHUB_TOKEN` with `packages: write`.
2. GitHub → **Packages** → open `nerdik` → set visibility (private recommended until you decide on a public repo).
3. On each VPS, log in once: `docker login ghcr.io` (PAT with `read:packages` or deploy token).

### Publish locally (same tags as CI)

```bash
docker login ghcr.io
GITHUB_OWNER=your-github-owner ./scripts/docker-publish.sh
```

Or with an explicit SHA:

```bash
GITHUB_OWNER=your-github-owner GIT_SHA=$(git rev-parse HEAD) ./scripts/docker-publish.sh
```

`GITHUB_OWNER` can also live in `.env` on the machine that publishes.

## Deploy (VPS required)

Deploy runs **automatically** after a successful **Release** workflow (which itself follows green CI + Docker on a `v*` tag). It deploys that commit’s GHCR SHA. You can still redeploy manually via Actions → **Deploy** → Run workflow (enter a git SHA or semver such as `1.0.0`). Staging is deployed manually on the VPS — see [deployment.md](deployment.md#staging-on-the-same-vps).

If deploy secrets are not configured, the workflow prints a skip message and exits successfully so the repo stays green before you have a server.

**Setup guide:** [github-deploy-setup.md](github-deploy-setup.md) — SSH keys, GitHub secrets, environments, and verification.

Composer and npm dependencies are installed during the Docker image build (CI), not at deploy time. Deploy pulls the pre-built `ghcr.io/<owner>/nerdik:<sha>` (or `:1.0.0`) image.

### Repository secrets

| Secret | Purpose |
|--------|---------|
| `DEPLOY_SSH_KEY` | Private SSH key for the deploy user |
| `DEPLOY_HOST_PROD` | Production VPS hostname or IP |
| `DEPLOY_USER` | SSH user (e.g. `deploy`) |

### Repository variables (optional, for smoke checks)

| Variable | Purpose |
|----------|---------|
| `PROD_APP_URL` | Base URL for production |

### GitHub environments

- **`production`** — used by prod deploy; add **required reviewers** under Settings → Environments for a manual approval gate.

### Server prerequisites

Before the first automated deploy:

1. VPS with Docker and Compose (see [deployment.md](deployment.md)).
2. Clone this repo (e.g. `/opt/nerdik`).
3. `.env` from [`.env.production.example`](../.env.production.example) with `GITHUB_OWNER` and `STAGING_DOMAIN` set.
4. `APP_DOMAIN`, `STAGING_DOMAIN`, and `ACME_EMAIL` in `.env` for Caddy.
5. `docker login ghcr.io` on the server.

Production deploy from the VPS:

```bash
cd /opt/nerdik
make deploy
```

Production deploy from GitHub Actions (git pull + explicit release SHA):

```bash
IMAGE_TAG=<sha> ./scripts/vps-deploy.sh
```

Both paths end in [`scripts/deploy.sh`](../scripts/deploy.sh): pull image, `up -d`, `migrate --force`, config/route/view cache, restart worker/scheduler/reverb.

### Promote a tested SHA

```bash
# After a release tag published ghcr.io/owner/nerdik:1.0.0 (and :sha)
cd /opt/nerdik-staging && IMAGE_TAG=1.0.0 make deploy
cd /opt/nerdik && IMAGE_TAG=1.0.0 make deploy
```

## Related commands

| Command | Use |
|---------|-----|
| `make check` | Run local CI parity (tests, audit, compose, gitleaks, pint); `FULL=1` adds Docker build |
| `make release` | `make check`, then bump VERSION, push tag, watch GitHub CI/CD + Release + Deploy, smoke `nerdik.app/up` (retry) |
| `make release-push` | Same publish as `make release`, without `make check` |
| `make release-repush` | Move an existing release tag onto HEAD and push it again after a failed GitHub run |
| `make deploy` | In this checkout: git pull + deploy latest SHA (`APP_ENV` selects prod vs staging) |
| `IMAGE_TAG=<sha\|semver> make deploy` | Pin deploy to a GHCR tag |
| `make down` | Stop this checkout's stack (use in `/opt/nerdik-staging` to leave prod up) |
| `make artisan …` | Sail locally; compose stack on VPS. Put `bin/` first on `PATH` so `--flags` pass through (see [development-workflow.md](development-workflow.md#make-passthrough-artisan-npm-composer-test)) |
| `make npm …` / `make composer …` | Sail-only package managers (same `PATH` tweak for `--flags`) |
| `make sync-from-prod` | Prod → this checkout (`local` or `staging`; blocked on `production`) |
| `make sync-to-staging` | Local Sail → VPS staging |
| `GITHUB_OWNER=… ./scripts/docker-publish.sh` | Build and push image from local machine (rare; CI usually publishes) |
