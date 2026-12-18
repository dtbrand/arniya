---
description: Triple-Sync Deployment Protocol — Local, GitHub origin main, Hostinger Live FTP
---

# 🚀 Triple-Sync Deployment Protocol

Based on [AI/DEPLOYMENT.md](file:///c:/Users/sai/Desktop/WhatsApp%20CRM/AI/DEPLOYMENT.md):

## 1. The 3-Step Synchronization Standard
Every code change or feature modification must execute all 3 steps:
1. **Local**: Edit and validate cleanly in workspace (php -l).
2. **GitHub**: Auto-commit with descriptive messages and push to origin main.
3. **Hostinger Live FTP**: Deploy modified files to /public_html/ on Hostinger server ([REDACTED_HOST]:21).

## 2. Production Details
- **FTP**: configure target values only through the secret store (`FTP_HOST`, `FTP_PORT`, `FTP_USER`, `FTP_PASS`, `FTP_REMOTE_DIR`). Use verified FTPS; never embed live credentials in project files.
- **Database**: configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` through the host secret store only.
- **Website URL**: https://jaihanumantex.in/
