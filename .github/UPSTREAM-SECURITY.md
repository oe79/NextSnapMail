# Upstream advisory monitoring

The GitHub workflow **Upstream security advisories** checks published
SnappyMail and Tachyon advisories daily. It reports new or updated items in a
dedicated tracking issue for manual review; it does not determine whether
NextSnapMail is affected, apply patches or publish advisories.

1. Create a dedicated, open issue for administrative monitoring.
2. Set the Actions repository variable `UPSTREAM_ADVISORY_ISSUE` to its issue
   number in Settings → Secrets and variables → Actions → Variables.
3. Subscribe to that issue and enable email for participating notifications
   in your GitHub account. No separate SMTP credentials are needed.
4. Once the workflow is on the default branch, run it manually once in Actions.

The 0.1.18 review serves as the initial baseline, not a declaration that all
listed findings have been fixed. Keep the bot's comment markers intact to
avoid duplicate notifications. Close only the individual reviews, not the
subscribed monitoring issue itself.

For a read-only check from a checkout, use
`node .github/scripts/upstream-security.cjs --dry-run`.
