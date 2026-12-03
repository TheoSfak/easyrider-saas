# Global Rule: EasyRide Clubs SaaS Workflow

Whenever working on the EasyRide Clubs SaaS project (`c:\Users\user\Desktop\Projects\EasyRide Clubs Saas`):
1. **Work in Workspace First**: All development, modifications, and testing occur in `c:\Users\user\Desktop\Projects\EasyRide Clubs SaaS`.
2. **Sync to XAMPP**: After any changes, immediately synchronize all files from workspace to `C:\xampp\htdocs\easyride-saas\` using `sync-xampp.ps1`.
3. **Auto Commit & Push After Passing All Tests**: Once all edits are complete and all relevant tests/lint checks pass cleanly (`OK`), automatically commit and push to GitHub (`origin main --tags`) with proper semantic versioning (`v1.x.y`) without asking the user for confirmation. (Never push if tests fail or changes remain unverified.)
4. **Pure PHP & MySQL**: All SaaS backend building, APIs, and routers must strictly use Pure/Vanilla PHP and Native MySQL (MariaDB) without external frameworks.
