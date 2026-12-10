#!/bin/sh

validate_environment() {
    case "$1" in
        staging|production) ;;
        *) echo "Unsupported environment: $1" >&2; exit 2 ;;
    esac
}

validate_image_tag() {
    case "$1" in
        *[!a-f0-9]*) echo "Image tag must be a lowercase hexadecimal SHA" >&2; exit 2 ;;
    esac
}

validate_image_repo() {
    case "$1" in
        ghcr.io/*) ;;
        *) echo "Image repository must be hosted on ghcr.io" >&2; exit 2 ;;
    esac
}

validate_deploy_path() {
    environment=$1
    image_tag=$2
    deploy_path=$3

    case "$deploy_path" in
        /*) ;;
        *) echo "Deploy path must be absolute" >&2; exit 2 ;;
    esac

    release_root=$(dirname "$deploy_path")
    release_tag=${deploy_path##*/}
    if [ "${release_root##*/}" != "$environment" ] || [ "$release_tag" != "$image_tag" ]; then
        echo "Deploy path must be DEPLOY_PATH/$environment/$image_tag" >&2
        exit 2
    fi
}

compose() {
    project_name=$1
    shift
    docker compose --env-file "$app_env_file" \
        --project-name "$project_name" \
        -f "$deploy_path/compose.yaml" -f "$deploy_path/compose.server.yaml" "$@"
}

proxy_compose() {
    DEPLOY_ROOT="$deploy_root" docker compose --env-file "$proxy_env_file" \
        --project-name pcb-proxy -f "$deploy_path/images/proxy/compose.yaml" "$@"
}
