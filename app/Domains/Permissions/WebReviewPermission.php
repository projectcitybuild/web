<?php

namespace App\Domains\Permissions;

enum WebReviewPermission: string
{
    case BAN_APPEALS_VIEW = 'web.review.ban_appeals.view';
    case BAN_APPEALS_DECIDE = 'web.review.ban_appeals.decide';
    case BUILD_RANK_APPS_VIEW = 'web.review.build_rank_apps.view';
    case BUILD_RANK_APPS_DECIDE = 'web.review.build_rank_apps.decide';
    case PLAYER_REPORTS_VIEW = 'web.review.player_reports.view';
    case PLAYER_REPORTS_UPDATE = 'web.review.player_reports.update';
    case SECURITY_ALERTS_VIEW = 'web.review.security_alerts.view';
    case SECURITY_ALERTS_UPDATE = 'web.review.security_alerts.update';
}
