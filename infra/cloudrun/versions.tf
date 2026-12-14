terraform {
  required_version = ">= 1.6"

  required_providers {
    google = {
      source  = "hashicorp/google"
      version = "~> 6.0"
    }
  }

  # Local state by default. For a shared setup, keep it in a GCS bucket:
  # backend "gcs" { bucket = "<project>-tfstate", prefix = "evcs" }
}

provider "google" {
  project = var.project_id
  region  = var.region
}
