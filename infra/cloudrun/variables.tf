variable "project_id" {
  description = "Google Cloud project to deploy into."
  type        = string
}

variable "region" {
  description = "Cloud Run and Artifact Registry region. Singapore, next to the Supabase database."
  type        = string
  default     = "asia-southeast1"
}

variable "service_name" {
  description = "Cloud Run service name."
  type        = string
  default     = "evcs-api"
}

variable "environment" {
  description = "Sentry environment name: staging or production."
  type        = string
  default     = "production"
}

variable "image" {
  description = "Image for the first deploy. Later deploys go through .github/workflows/cloudrun-deploy.yml, which Terraform then leaves alone."
  type        = string
  default     = "us-docker.pkg.dev/cloudrun/container/hello"
}

variable "cors_allowed_origins" {
  description = "Comma-separated frontend origins allowed by CORS, as on Railway."
  type        = string
}

variable "max_instances" {
  description = "Upper bound on instances. 0.5 GB each, like the Railway service."
  type        = number
  default     = 2
}

variable "github_repository" {
  description = "owner/name of the GitHub repository allowed to deploy through Workload Identity Federation."
  type        = string
  default     = "Vincent-PoC/vincent-poc"
}
