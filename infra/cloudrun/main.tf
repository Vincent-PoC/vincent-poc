# Migration path off Railway (docs: README.md in this folder). Nothing here is
# applied by CI: run it by hand once a Google Cloud project with billing exists.
# The database stays on Supabase; only the API container moves.

locals {
  apis = [
    "run.googleapis.com",
    "artifactregistry.googleapis.com",
    "secretmanager.googleapis.com",
    "iam.googleapis.com",
    "iamcredentials.googleapis.com",
    "sts.googleapis.com",
  ]

  # The same variables Railway holds. Terraform creates the empty secrets; their
  # values are added with gcloud (README), so they never enter the Terraform state.
  secrets = ["APP_KEY", "DB_URL", "ADMIN_EMAIL", "ADMIN_PASSWORD", "SENTRY_LARAVEL_DSN", "OPS_INGEST_TOKEN"]
}

resource "google_project_service" "apis" {
  for_each           = toset(local.apis)
  service            = each.key
  disable_on_destroy = false
}

# Images are copied here from GHCR by the deploy workflow: Cloud Run pulls from
# Artifact Registry, and the image built by main.yml is reused as it is.
resource "google_artifact_registry_repository" "evcs" {
  location      = var.region
  repository_id = "evcs"
  format        = "DOCKER"
  description   = "EVCS API images, copied from GHCR"

  cleanup_policies {
    id     = "keep-recent"
    action = "KEEP"
    most_recent_versions {
      keep_count = 5
    }
  }

  depends_on = [google_project_service.apis]
}

# Runtime identity of the API: it may read its own secrets and nothing else.
resource "google_service_account" "api" {
  account_id   = "evcs-api"
  display_name = "EVCS API (Cloud Run runtime)"
  depends_on   = [google_project_service.apis]
}

resource "google_secret_manager_secret" "api" {
  for_each  = toset(local.secrets)
  secret_id = "evcs-${lower(replace(each.key, "_", "-"))}"

  replication {
    auto {}
  }

  depends_on = [google_project_service.apis]
}

resource "google_secret_manager_secret_iam_member" "api" {
  for_each  = google_secret_manager_secret.api
  secret_id = each.value.id
  role      = "roles/secretmanager.secretAccessor"
  member    = "serviceAccount:${google_service_account.api.email}"
}

resource "google_cloud_run_v2_service" "api" {
  name                = var.service_name
  location            = var.region
  ingress             = "INGRESS_TRAFFIC_ALL"
  deletion_protection = false

  template {
    service_account                  = google_service_account.api.email
    max_instance_request_concurrency = 40

    # Scales to zero when idle, like Railway's sleep: the first request after a
    # quiet spell waits for a cold start (the web shows "server is waking up").
    scaling {
      min_instance_count = 0
      max_instance_count = var.max_instances
    }

    containers {
      image = var.image

      ports {
        container_port = 8080
      }

      resources {
        limits = {
          cpu    = "1"
          memory = "512Mi"
        }
        cpu_idle = true
      }

      # The production defaults (APP_ENV, opcache, migrations on start) are in
      # the image (api/Dockerfile, stage production).
      env {
        name  = "SENTRY_ENVIRONMENT"
        value = var.environment
      }

      env {
        name  = "CORS_ALLOWED_ORIGINS"
        value = var.cors_allowed_origins
      }

      dynamic "env" {
        for_each = google_secret_manager_secret.api
        content {
          name = env.key
          value_source {
            secret_key_ref {
              secret  = env.value.secret_id
              version = "latest"
            }
          }
        }
      }

      # /api/ping needs no database, so a slow Supabase does not kill the instance.
      startup_probe {
        http_get {
          path = "/api/ping"
          port = 8080
        }
        initial_delay_seconds = 5
        period_seconds        = 5
        failure_threshold     = 24
      }

      liveness_probe {
        http_get {
          path = "/api/ping"
          port = 8080
        }
        period_seconds = 30
      }
    }
  }

  # The deploy workflow sets the image and the commit (RAILWAY_GIT_COMMIT_SHA,
  # read by /api/ping). Terraform owns everything else at creation; change env
  # vars afterwards with `gcloud run services update --update-env-vars`.
  lifecycle {
    ignore_changes = [
      client,
      client_version,
      template[0].containers[0].image,
      template[0].containers[0].env,
    ]
  }

  depends_on = [google_secret_manager_secret_iam_member.api]
}

# The API is public, like on Railway: read endpoints are open, admin ones need a token.
resource "google_cloud_run_v2_service_iam_member" "public" {
  name     = google_cloud_run_v2_service.api.name
  location = var.region
  role     = "roles/run.invoker"
  member   = "allUsers"
}

# GitHub Actions signs in with an OIDC token from this repository only: no
# long-lived Google key is stored in GitHub.
resource "google_iam_workload_identity_pool" "github" {
  workload_identity_pool_id = "github"
  display_name              = "GitHub Actions"
  depends_on                = [google_project_service.apis]
}

resource "google_iam_workload_identity_pool_provider" "github" {
  workload_identity_pool_id          = google_iam_workload_identity_pool.github.workload_identity_pool_id
  workload_identity_pool_provider_id = "github"
  display_name                       = "GitHub OIDC"
  attribute_condition                = "assertion.repository == \"${var.github_repository}\""

  attribute_mapping = {
    "google.subject"       = "assertion.sub"
    "attribute.repository" = "assertion.repository"
  }

  oidc {
    issuer_uri = "https://token.actions.githubusercontent.com"
  }
}

resource "google_service_account" "deploy" {
  account_id   = "evcs-deploy"
  display_name = "EVCS deploy (GitHub Actions)"
  depends_on   = [google_project_service.apis]
}

resource "google_service_account_iam_member" "deploy_wif" {
  service_account_id = google_service_account.deploy.name
  role               = "roles/iam.workloadIdentityUser"
  member             = "principalSet://iam.googleapis.com/${google_iam_workload_identity_pool.github.name}/attribute.repository/${var.github_repository}"
}

# Deploy may push images, update this one service, and run it as the runtime account.
resource "google_artifact_registry_repository_iam_member" "deploy_push" {
  location   = google_artifact_registry_repository.evcs.location
  repository = google_artifact_registry_repository.evcs.name
  role       = "roles/artifactregistry.writer"
  member     = "serviceAccount:${google_service_account.deploy.email}"
}

resource "google_cloud_run_v2_service_iam_member" "deploy_run" {
  name     = google_cloud_run_v2_service.api.name
  location = var.region
  role     = "roles/run.developer"
  member   = "serviceAccount:${google_service_account.deploy.email}"
}

resource "google_service_account_iam_member" "deploy_act_as_api" {
  service_account_id = google_service_account.api.name
  role               = "roles/iam.serviceAccountUser"
  member             = "serviceAccount:${google_service_account.deploy.email}"
}
