# Public Demo Deployment

This project can run as a Docker web service on Render, with MongoDB Atlas as its database. The Blueprint in `render.yaml` configures the service for the `main` branch, sets production mode, disables licence-document uploads, and seeds the demo inventory once after the first successful deployment.

## Before deploying

- The GitHub repository must be connected to your Render account.
- Create an Atlas database user with read/write access to the demo database. Add the Render service's outbound IP addresses to the Atlas network access list; do not put database credentials in GitHub.
- Choose a unique admin password of at least 16 characters. Enter it as `DRIVEZY_ADMIN_PASSWORD` when Render prompts for the Blueprint secret. It is not committed to the repository.

## Deploy

1. In Render, create a new Blueprint from `nancy-saw/Drivezy` and select the `main` branch.
2. Set `DRIVEZY_MONGODB_URI` to the Atlas connection URI when prompted. Keep it private.
3. Set `DRIVEZY_ADMIN_PASSWORD` to the unique password you chose. Keep it private.
4. Apply the Blueprint. Render builds the Docker image and creates a Singapore service URL. The initial deploy hook runs `php database/seed.php` to create indexes and load demo inventory.
5. Check the initial deploy-hook logs for the seed completion message, then open the service URL. Sign in to the admin panel as `superadmin` with the password supplied to Render. Visitors can register customer accounts; bundled customer accounts are inactive in production.

The public demo intentionally disables driving-licence uploads. Licence files are excluded from Git and Docker build contexts, direct requests to the licence upload directory are denied, and existing licence downloads require an authenticated owner or admin session. Do not upload real customer documents or payment credentials to the demo.

The service uses its ephemeral filesystem: uploaded vehicle images are not durable across redeploys. The bundled fleet uses committed SVG images, so the public demo works without persistent upload storage. Payment processing remains simulated.

The generated Render URL is sufficient for the demo. `drivezy` by itself is not a custom domain; add a fully qualified domain name in Render if you own one.

## Local production-mode checks

To test the production seed safeguards against a fresh test database, set `APP_ENV=production`, `DRIVEZY_ADMIN_PASSWORD` to a unique 16+ character value, and `DRIVEZY_ENABLE_LICENCE_UPLOADS=false` before running `php database/seed.php`. Use a separate database from any local data.
