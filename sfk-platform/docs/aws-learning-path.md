# Learning AWS for the deployment

What to study before following [deploy-aws.md](deploy-aws.md) (EC2 + Docker Compose, RDS PostgreSQL, S3, SES, ECR,
GitHub Actions with OIDC, SSM Run Command). Researched 2026-12-03 from each course's full syllabus on Udemy.

**Result:** no course on Udemy or YouTube deploys a Dockerized Laravel app the way this project does. The plan below
takes the matching sections from two courses (about 13 hours instead of 60+) and covers the rest with two written
guides.

## The plan

### 1. Ultimate AWS Certified Solutions Architect Associate — Stéphane Maarek (Udemy)

<https://www.udemy.com/course/aws-certified-solutions-architect-associate-saa-c03/> — updated 12/2026, 4.7 (302k
ratings), 27 h, English (Japanese auto-subtitles). Watch only these sections (about 9–10 h):

| Section | deploy-aws.md step |
|---|---|
| 3 Getting started with AWS, 4 IAM & AWS CLI | 1. Secure the account, 5. IAM role for the server |
| 5 EC2 Fundamentals, 6 EC2 – Solutions Architect Associate Level | 2. Security groups, 7. Launch the EC2 server (user data, Elastic IP) |
| 9 RDS + Aurora + ElastiCache (RDS part) | 4. RDS PostgreSQL (the lab uses MySQL; the steps are the same) |
| 10 Route 53 | 8. Domain and mail |
| 12 Amazon S3 Introduction, 14 Amazon S3 Security | 3. S3 bucket for uploads |
| 18 Containers on AWS (ECR part only) | 6. ECR repository |
| 24 AWS Monitoring & Audit (CloudWatch) | running the server |

Skip the rest: exam material for services this project does not use (ELB/ASG, serverless, Kinesis, analytics, ML, …).

### 2. GitHub Actions – The Complete Guide — Maximilian Schwarzmüller (Udemy)

<https://www.udemy.com/course/github-actions-the-complete-guide/> — updated 11/2025, 4.7 (12.7k ratings), 10 h,
English. Watch sections 3, 6, 8 and 10 (about 4 h):

| Section | deploy-aws.md step |
|---|---|
| 3 Basic Building Blocks & Components | 10. the deploy workflow |
| 6 Using Environment Variables & Secrets (incl. repository environments) | 9. GitHub variables |
| 8 Jobs & Docker Containers | building the image |
| 10 Security & Permissions (OpenID Connect, AWS permissions) | 9. GitHub → AWS without keys (OIDC) |

Its examples use older action versions (`actions/checkout@v3`); use the versions in our workflow.

### 3. Not covered by any course — written guides

- GitHub Actions → AWS with OIDC, end to end:
  <https://builder.aws.com/content/3JRVVdRPniMFIanffSOQPANQgoA/continuous-deployment-to-aws-with-github-actions-and-oidc-say-goodbye-to-long-lived-credentials>
- Deploying to EC2 through SSM Run Command (no SSH), with ECR pull rights on the instance role:
  <https://mhdomer.github.io/posts/cicd-prerequisites-walkthrough/>
- GitHub's reference for OIDC in AWS:
  <https://docs.github.com/en/actions/how-tos/secure-your-work/security-harden-deployments/oidc-in-aws>
- SES (domain identity, DKIM, leaving the sandbox) and Systems Manager Run Command: the AWS documentation.

### Japanese alternative for step 1

【AWS】【初心者向け入門講座】…【PHP・Laravelもあり】 — 世界のアオキ (Udemy)
<https://www.udemy.com/course/aws-basic-monpro/> — updated 3/2026, 4.2 (348 ratings), 8.7 h, Japanese. Hands-on EC2,
VPC, RDS connected from EC2, S3 through an IAM role with the PHP SDK, Route 53, SES and a 22-minute Laravel deploy
section. No Docker, ECR, CI/CD, SSM or HTTPS: add Maarek's section 18 (or the AWS docs) for ECR, and keep step 2.

## Checked and not recommended

| Course | Why not |
|---|---|
| Docker & Kubernetes: The Practical Guide (Udemy, 4/2026, 4.7) | The Laravel section is local development only; the AWS part deploys a Node.js app from Docker Hub, then moves to ECS and MongoDB Atlas. Our production image (`docker/render/Dockerfile`) already exists. |
| Complete AWS ECS Bootcamp (Udemy, 12/2021, recorded 2020) | Has a Laravel + Docker + ECR + RDS + HTTPS project, but on ECS with CodeCommit/CodePipeline and MySQL, and about five years old. |
| Wix Laravel APIシステム開発講座 (Udemy, 11/2023) | Laravel 8/9, half the course is Wix and the Twitter API; no Docker or S3. |
| YouTube Laravel-on-AWS videos (Dockerized Laravel on EC2; Laravel + EC2 + RDS; Laravel CI/CD with CodeDeploy + Bitbucket) | Each covers one piece; none uses ECR, GitHub Actions OIDC or SSM. |

Check each course's "last updated" date before buying; Udemy prices are usually much lower during its frequent sales.
