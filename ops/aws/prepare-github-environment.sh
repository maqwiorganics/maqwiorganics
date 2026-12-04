#!/usr/bin/env bash
set -euo pipefail
repo=maqwiorganics/maqwiorganics
name=aws-production
endpoint="repos/$repo/environments/$name"
[[ $# == 0 || ( $# == 4 && $1 == --configure ) ]] || {
  echo "Usage: $0 [--configure PRIVATE_KEY HOST KNOWN_HOSTS_FILE]" >&2
  exit 2
}
owner=$(gh api "repos/$repo" --jq .owner.login)
actor=$(gh api user --jq .login)
[[ $owner == maqwiorganics ]]
if [[ $# == 0 ]]; then
  printf 'Repository owner %s, authenticated operator %s\n' "$owner" "$actor"
  gh api "repos/$repo/environments" --jq '[.environments[] | select(.name == "aws-production") | {name,protection_rules,deployment_branch_policy}]'
  exit
fi
[[ $actor == "$owner" ]] || { echo 'Authenticate GitHub CLI as the Maqwi repository owner first.' >&2; exit 1; }
key=$2 host=$3 known_hosts=$4
[[ -r $key && -r $known_hosts && $host =~ ^[a-zA-Z0-9.-]+$ ]]
ssh-keygen -F "$host" -f "$known_hosts" >/dev/null
owner_id=$(gh api "users/$owner" --jq .id)
req=$(jq -nc --argjson id "$owner_id" '
  {reviewers:[{type:"User",id:$id}],prevent_self_review:false,
   deployment_branch_policy:{protected_branches:false,custom_branch_policies:true}}')
printf '%s' "$req" | gh api -X PUT "$endpoint" --input - >/dev/null
rules=$(gh api "$endpoint/deployment-branch-policies")
if ! jq -e '.branch_policies | any(.name == "main" and .type == "branch")' <<<"$rules" >/dev/null; then
  gh api -X POST "$endpoint/deployment-branch-policies" -f name=main -f type=branch >/dev/null
fi
gh api "$endpoint/deployment-branch-policies" --jq '.branch_policies | map({name,type})' |
  jq -e '. == [{name:"main",type:"branch"}]' >/dev/null
gh api "$endpoint" | jq -e --arg owner "$owner" '
  .deployment_branch_policy.custom_branch_policies == true and
  ([.protection_rules[] | select(.type == "required_reviewers") | .reviewers[] |
      {type,login:.reviewer.login}] == [{type:"User",login:$owner}])' >/dev/null
gh variable set MAQWI_AWS_DEPLOY_ENABLED --repo "$repo" --env "$name" --body false
gh variable set MAQWI_AWS_HOST --repo "$repo" --env "$name" --body "$host"
gh variable set MAQWI_AWS_KNOWN_HOSTS --repo "$repo" --env "$name" < "$known_hosts"
gh secret set MAQWI_AWS_DEPLOY_KEY --repo "$repo" --env "$name" < "$key"
echo 'Protected environment configured and deployment left disabled.'
