# Global Rule: EasyRide Clubs SaaS Workflow

Whenever working on the EasyRide Clubs SaaS project (`c:\Users\user\Desktop\EasyRide Clubs Saas`):
1. **Work on Desktop First**: All development, modifications, and testing occur in `c:\Users\user\Desktop\EasyRide Clubs Saas`.
2. **Sync to XAMPP**: After any changes, immediately synchronize all files from Desktop to `C:\xampp\htdocs\easyride-saas\` using `sync-xampp.ps1`.
3. **GitHub Sync on Demand with Version**: Do NOT sync or push to GitHub automatically. Synchronize to GitHub ONLY when explicitly instructed by the user, providing proper versioning (commit message & version tags).
4. **Pure PHP & MySQL**: All SaaS backend building, APIs, and routers must strictly use Pure/Vanilla PHP and Native MySQL (MariaDB) without external frameworks.
