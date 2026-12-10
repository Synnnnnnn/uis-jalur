# Deploying e-LNPT UIS

A runbook for the online prototype: one Ubuntu server, prepared by Ansible, running the app
with Docker Compose, deployed by GitHub Actions on every push to `main`.

| Who | Owns | Files |
|---|---|---|
| **Ansible** | The server: users, SSH, firewall, fail2ban, updates, Docker, settings files, backup schedule | `deploy/ansible/` |
| **Docker** | What runs: the app image, Caddy (HTTPS), MariaDB | `Dockerfile`, `.dockerignore`, `deploy/compose.yml`, `deploy/Caddyfile` |
| **GitHub Actions** | Which version runs: test, build, scan, push, deploy | `.github/workflows/` |

```
push to main ─> tests ─> build image ─> Trivy scan ─> push to GHCR ─> your approval ─> SSH: elnpt-deploy <sha>

server:  internet ─443─> caddy ─8080─> app (Laravel, non-root) ─3306─> db (MariaDB, no internet)
```

---

## 0. Which data goes online

**The online prototype uses fictional sample data** (section 7): a made-up faculty of 15
staff with realistic names, grades and positions, and demo LNPTs. No real staff.

Real staff data online needs, first, written approval from UIS (the stakeholder and UIS's
data protection officer), and preferably a server in Malaysia so the data doesn't leave the
country. Until then, real data stays on your own machine. Never copy your local database,
the staff CSV or `storage/app/private` to the server.

---

## 1. Keys you need (on your laptop)

```bash
# Your admin key (skip if you already have one)
ssh-keygen -t ed25519 -C "firdaus-laptop"

# The CI deploy key. No passphrase: GitHub Actions uses it unattended.
# On the server it can only run the deploy script.
ssh-keygen -t ed25519 -N "" -C "github-actions-deploy" -f elnpt_ci

# The backup key pair (https://github.com/FiloSottile/age).
# The output shows "Public key: age1...": that goes into the vault.
# Keep elnpt-backup-key.txt in your password manager, then delete the file.
age-keygen -o elnpt-backup-key.txt
```

You also need a GitHub **classic** token with **only `read:packages`** and an expiry date
(Settings > Developer settings > Personal access tokens). The server uses it to pull the image.

---

## 2. Create the server

DigitalOcean (or any provider giving you Ubuntu 24.04 with root SSH access):

- **Image:** Ubuntu 24.04 LTS. **Size:** 2 GB RAM / 1 vCPU is enough.
- **Authentication:** SSH key (your admin public key). Ansible logs in as root once with it.
- No initialization script needed: Ansible does the setup.
- Turn on **Monitoring**. Optional: weekly **Backups**.

**Cloud firewall** (DigitalOcean: Networking > Firewalls), applied to the server:

| Inbound | Port | Sources |
|---|---|---|
| SSH | 22 | All (GitHub Actions connects from changing addresses) |
| HTTP | 80 | All |
| HTTPS | 443 TCP and UDP | All |

**DNS:** an `A` record for your domain pointing at the server's IP.

---

## 3. Prepare the server with Ansible

On your laptop (Linux, macOS or WSL on Windows):

```bash
python3 -m pip install --user ansible     # includes the ansible.posix and community.general collections
cd deploy/ansible
cp inventory.example.yml inventory.yml    # set ansible_host to the server's IP
```

Edit `group_vars/elnpt/vars.yml`: your admin username, both public keys (yours and
`elnpt_ci.pub`), domain, email, image name and mail server.

Create the encrypted secrets file:

```bash
cp vault.example.yml group_vars/elnpt/vault.yml
nano group_vars/elnpt/vault.yml            # APP_KEY, DB passwords, demo password, age key, GHCR token
ansible-vault encrypt group_vars/elnpt/vault.yml
```

`inventory.yml` and `vault.yml` are git-ignored. Keep the vault password in your password manager.

Run it:

```bash
# First run on a fresh server: as root (the only account that exists yet).
ansible-playbook site.yml -e ansible_user=root --ask-vault-pass

# Every run after that: as your admin user. Root login is now off.
ansible-playbook site.yml --ask-vault-pass

# See what a run would change, without changing anything:
ansible-playbook site.yml --ask-vault-pass --check --diff
```

The playbook stops before changing anything if a setting still says `REPLACE`. It's safe to
run again at any time: it puts the server back to the described state, and keeps the app
version GitHub Actions deployed last.

Check:

```bash
ssh firdaus@<server-ip>
sudo ufw status verbose            # 22 (limit), 80, 443
sudo fail2ban-client status sshd
docker compose version
ssh root@<server-ip>               # from your laptop: must be refused
```

**The server's host key, for GitHub** (so the pipeline only ever deploys to this machine).
On the server: `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`. On your laptop:

```bash
ssh-keyscan -t ed25519 <server-ip> > known_hosts_elnpt
ssh-keygen -lf known_hosts_elnpt   # must show the same fingerprint
```

---

## 4. GitHub settings

Repository (private) > Settings:

1. **Environments > New environment "production"**
   - Required reviewers: yourself (every deploy waits for your approval).
   - Deployment branches: `main` only.
   - Secrets: `DEPLOY_HOST` (server IP or domain), `DEPLOY_SSH_KEY` (contents of
     `elnpt_ci`, the private key), `DEPLOY_KNOWN_HOSTS` (contents of `known_hosts_elnpt`).
2. **Actions > General > Workflow permissions:** "Read repository contents".
3. **Branches:** protect `main`: require a pull request and the `tests` check.
4. **Code security:** Dependabot alerts and security updates; secret scanning with push protection.

Then delete `elnpt_ci` and `known_hosts_elnpt` from your laptop.

---

## 5. First deploy

Push to `main` (or Actions > deploy > Run workflow):

1. `tests`: Pint, PHPStan and Pest (`composer ci:check`; run `composer test` before pushing).
2. `image`: build, Trivy scan (fails on fixable CRITICAL issues), push to GHCR.
3. `deploy`: waits for your approval, then `elnpt-deploy <sha>` on the server: pull, start,
   wait for `/up`, roll back if it isn't healthy. The app migrates the database on start.

Caddy fetches the HTTPS certificate on first start.

---

## 6. Admin commands on the server

`/opt/elnpt` belongs to the `deploy` user, so run compose with the file path (add the alias
to `~/.bashrc`):

```bash
alias dc='sudo docker compose -f /opt/elnpt/compose.yml'
```

---

## 7. Data

```bash
# Rubric, 2019 mapping, placeholder NC/TNC (random passwords in production).
dc exec app php artisan db:seed --force

# Your admin account, with a strong password (typed, or --generate to show one once).
dc exec app php artisan lnpt:create-admin you@example.com --name="Firdaus"

# Fictional faculty (15 staff), then demo LNPTs for them.
dc exec app php artisan db:seed --class=SampleFacultySeeder --force
dc exec app php artisan db:seed --class=DemoEvaluationSeeder --force
```

Sample accounts sign in with their `@sampel.uis.test` email (for example
`aisyah.noor@sampel.uis.test` is a lecturer, `hafiz.zainuddin@sampel.uis.test` a Ketua
Jabatan, `roslina@sampel.uis.test` the Dekan) and the demo password from the vault
(`vault_demo_password`). Share it only with testers. On the server, the demo seeders only
ever touch these sample accounts, never anyone else.

To reset the demo, run the two sample seeders again.

**Real staff** (only after written approval, section 0): `lnpt:import-staff` with the CSV
copied in by `dc cp`, then delete every copy of the file. Imported staff sign in with
"Lupa kata laluan", so mail must work first.

---

## 8. Day to day

| Task | How |
|---|---|
| Deploy | Merge to `main`, approve in Actions |
| Logs | `dc logs -f app` (or `caddy`, `db`) |
| Roll back | `sudo -u deploy /usr/local/sbin/elnpt-deploy <older-commit-sha>` (images kept a week; migrations are not undone) |
| Maintenance mode | `dc exec app php artisan down` / `up` |
| Change a setting | Edit `vars.yml` or `ansible-vault edit group_vars/elnpt/vault.yml`, re-run the playbook, then `dc up -d app` |
| Deploy history | `sudo cat /opt/elnpt/deployments.log` |
| Server updates | Automatic (security); reboots at 03:30 when needed |

---

## 9. Backups

Ansible schedules `/usr/local/sbin/elnpt-backup` every night at 02:15: the database and
uploaded files, encrypted to your age public key, kept 14 days in `/var/backups/elnpt`.

- Run one now: `sudo /usr/local/sbin/elnpt-backup && sudo ls -lh /var/backups/elnpt`.
- Copy them off the server (another machine, or object storage). They're encrypted, so that's safe.
- Test a restore once a month (commands at the top of `deploy/backup.sh`).

---

## 10. Security checklist

**Server (Ansible)**
- [ ] SSH: keys only, no root, only the admin and `deploy` users
- [ ] `deploy` key locked to `elnpt-deploy`; no passwords on either account
- [ ] Cloud firewall + UFW (22 rate-limited, 80, 443); fail2ban on SSH
- [ ] Automatic security updates; kernel and network hardening (sysctl)
- [ ] Settings files `0600`, owned by `deploy`; secrets only in the encrypted vault

**Containers**
- [ ] App runs as `www-data`, no capabilities, `no-new-privileges`, memory/process limits
- [ ] Only Caddy publishes ports; the database network has no internet
- [ ] Image has no `.env`, storage, tests or local caches; passes the Trivy scan
- [ ] Docker logs rotated

**Application**
- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] HTTPS only, HSTS, secure + encrypted session cookies, 60-minute idle timeout
- [ ] Security headers (frames denied, nosniff, referrer policy, noindex)
- [ ] Strong passwords in production; login throttling sees real client IPs
- [ ] No well-known accounts (production seeding, `lnpt:create-admin`, demo password from the vault)
- [ ] Evidence files only through the access-checked download route
- [ ] Two-factor authentication on for HR and admin accounts

**Pipeline**
- [ ] Private repo; protected `main`; deploys need approval
- [ ] Actions pinned to commit SHAs; Trivy pinned; Dependabot on
- [ ] Deploy secrets only in the `production` environment; server's GHCR token read-only and expiring

**Data**
- [ ] Online data is fictional, or there is written approval for real data
- [ ] Backups encrypted, copied off the server, restore tested

---

## 11. Next steps

- **Security review:** run the Claude Security scan on the codebase once before going
  online, and work through OWASP ASVS Level 1 as a checklist.
- Require 2FA for HR and admin in code.
- Content-Security-Policy (test with Livewire and Alpine on a branch first).
- Pin base images by digest; Dependabot keeps them current.
- An outside uptime check on `/up`.
- SSH only over a VPN (Tailscale or WireGuard), so port 22 can close.
- Run the playbook from CI against a throwaway server (or with Molecule) to test it.
