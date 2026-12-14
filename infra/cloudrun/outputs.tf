output "api_url" {
  description = "The Cloud Run URL. Use it as PRODUCTION_API_URL / NUXT_PUBLIC_API_BASE after the switch."
  value       = google_cloud_run_v2_service.api.uri
}

output "github_variables" {
  description = "Repository variables for .github/workflows/cloudrun-deploy.yml."
  value = {
    CLOUDRUN_ENABLED               = "true"
    GCP_PROJECT_ID                 = var.project_id
    GCP_REGION                     = var.region
    CLOUDRUN_SERVICE               = var.service_name
    GCP_WORKLOAD_IDENTITY_PROVIDER = google_iam_workload_identity_pool_provider.github.name
    GCP_DEPLOY_SERVICE_ACCOUNT     = google_service_account.deploy.email
  }
}

output "secret_ids" {
  description = "Secret Manager secrets to fill with gcloud (README)."
  value       = { for k, s in google_secret_manager_secret.api : k => s.secret_id }
}
