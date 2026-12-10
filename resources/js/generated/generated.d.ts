declare namespace App {
    export namespace Core {
        export namespace Data {
            export type JobQueue =
                "critical" | "interactive" | "default" | "bulk" | "maintenance";
            export type NotificationChannel = "mail" | "discord";
        }
        export namespace Domains {
            export namespace Auditing {
                export namespace Changes {
                    export namespace ArrayDiff {
                        export type ArrayWrapState =
                            "added" | "kept" | "removed";
                    }
                }
            }
            export namespace Environment {
                export type EnvironmentLevel =
                    "production" | "staging" | "testing" | "local";
            }
        }
    }
    export namespace Domains {
        export namespace BackgroundJobs {
            export namespace Data {
                export type BackgroundJobRange = "1h" | "24h" | "7d" | "30d";
                export type BackgroundJobRunStatus =
                    "queued" | "running" | "succeeded" | "failed";
            }
        }
        export namespace BanAppeals {
            export namespace Data {
                export type BanAppealStatus =
                    | "pending"
                    | "accepted_unban"
                    | "accepted_tempban"
                    | "denied";
            }
        }
        export namespace Bans {
            export namespace Data {
                export type UnbanType = "expired" | "manual" | "appealed";
            }
        }
        export namespace BuilderRankApplications {
            export namespace Data {
                export type ApplicationStatus =
                    "pending" | "approved" | "denied";
                export type BuilderRank = 0 | 1 | 2 | 3;
            }
        }
        export namespace Commands {
            export namespace Data {
                export type CommandActorType =
                    "player" | "console" | "command_block" | "rcon" | "unknown";
                export type CommandExecutionOutcome =
                    "success" | "failure" | "unknown";
            }
        }
        export namespace ItemContentModeration {
            export namespace Data {
                export type ItemContentScanStatus =
                    "pending" | "clean" | "flagged" | "failed";
                export type ItemContentType = "sign" | "book" | "item_rename";
            }
        }
        export namespace Permissions {
            export type WebManagePermission =
                | "web.manage.roles.view"
                | "web.manage.roles.edit"
                | "web.manage.roles.assign"
                | "web.manage.permissions.view"
                | "web.manage.permissions.edit"
                | "web.manage.permissions.assign"
                | "web.manage.accounts.view"
                | "web.manage.accounts.edit"
                | "web.manage.accounts.view_email"
                | "web.manage.uuid_bans.view"
                | "web.manage.uuid_bans.edit"
                | "web.manage.ip_bans.view"
                | "web.manage.ip_bans.edit"
                | "web.manage.warnings.view"
                | "web.manage.warnings.edit"
                | "web.manage.players.view"
                | "web.manage.players.edit"
                | "web.manage.players.view_ips"
                | "web.manage.badges.view"
                | "web.manage.badges.edit"
                | "web.manage.warps.view"
                | "web.manage.warps.edit"
                | "web.manage.homes.view"
                | "web.manage.homes.edit"
                | "web.manage.servers.view"
                | "web.manage.servers.edit"
                | "web.manage.server_tokens.view"
                | "web.manage.server_tokens.edit"
                | "web.manage.remote_config.edit"
                | "web.manage.donations.view"
                | "web.manage.donations.edit"
                | "web.manage.player_mail.send";
            export type WebReviewPermission =
                | "web.review.ban_appeals.view"
                | "web.review.ban_appeals.decide"
                | "web.review.build_rank_apps.view"
                | "web.review.build_rank_apps.decide"
                | "web.review.player_reports.view"
                | "web.review.player_reports.update"
                | "web.review.security_alerts.view"
                | "web.review.security_alerts.update";
        }
        export namespace PlayerMail {
            export namespace Data {
                export type MailCategory = "direct" | "announcement" | "system";
                export type PlayerMailBroadcastStatus =
                    "queued" | "processing" | "completed" | "failed";
            }
        }
        export namespace PlayerReports {
            export namespace Data {
                export type PlayerReportStatus = "open" | "completed";
                export type PlayerReportVisibility =
                    "standard" | "administrators";
            }
        }
        export namespace Players {
            export namespace Data {
                export type MoveMode = "walk" | "fly";
                export type TeleportMode = "off" | "request" | "auto";
            }
        }
        export namespace SecurityAlerts {
            export namespace Data {
                export type SecurityAlertResolutionReason =
                    | "confirmed_violation"
                    | "false_positive"
                    | "handled_resolved"
                    | "other";
                export type SecurityAlertSeverity =
                    "low" | "medium" | "high" | "critical";
                export type SecurityAlertStatus =
                    "open" | "investigating" | "closed";
            }
        }
    }
    export namespace Http {
        export namespace Data {
            export type AdminAccountActivationData = {
                id: number;
                account_id: number;
                created_at: string | null;
                updated_at: string | null;
                expires_at: string;
            };
            export type AdminAccountBadgeData = {
                id: number;
                display_name: string;
                unicode_icon: string;
                list_hidden: boolean;
                created_at: string | null;
                updated_at: string | null;
                accounts_count?: number | null;
                pivot?: App.Http.Data.AdminAccountBadgePivotData | null;
            };
            export type AdminAccountBadgePivotData = {
                account_id: number;
                badge_id: number;
            };
            export type AdminAccountData = {
                id: number;
                username: string;
                email: string;
                activated: boolean;
                terms_accepted: number | boolean | null;
                last_login_at: string | null;
                is_totp_enabled: boolean;
                created_at: string | null;
                updated_at: string | null;
                roles: App.Http.Data.AdminAccountRoleData[] | null;
                badges: App.Http.Data.AdminAccountBadgeData[] | null;
                minecraft_account: App.Http.Data.MinecraftPlayerData[] | null;
                discord_account: App.Http.Data.AdminDiscordAccountData | null;
                donations: App.Http.Data.AdminDonationData[] | null;
                email_change_requests:
                    App.Http.Data.AdminEmailChangeData[] | null;
                activations: App.Http.Data.AdminAccountActivationData[] | null;
            };
            export type AdminAccountRoleData = {
                id: number;
                name: string;
                alias: string | null;
                is_default: boolean;
                is_admin: boolean;
                minecraft_name: string | null;
                minecraft_display_name: string;
                minecraft_hover_text: string;
                display_priority: number | null;
                role_type: string | null;
                additional_homes: number | null;
                pivot?: App.Http.Data.AdminAccountRolePivotData | null;
            };
            export type AdminAccountRolePivotData = {
                account_id: number;
                role_id: number;
            };
            export type AdminAccountSummaryData = {
                name: string;
                avatarUuid: string | null;
            };
            export type AdminAuditArrayEntryData = {
                state: string;
                text: string;
            };
            export type AdminAuditChangeData = {
                attribute: string;
                description: string;
                oldValue: App.Http.Data.AdminAuditValueData;
                newValue: App.Http.Data.AdminAuditValueData;
                oldEntries: App.Http.Data.AdminAuditArrayEntryData[] | null;
                newEntries: App.Http.Data.AdminAuditArrayEntryData[] | null;
            };
            export type AdminAuditDetailData = {
                id: number;
                actor: string;
                subject: App.Http.Data.AdminAuditValueData;
                event: string;
                createdAt: string;
                changes: App.Http.Data.AdminAuditChangeData[];
            };
            export type AdminAuditListEntryData = {
                id: number;
                actor: string;
                action: string;
                event: string;
                subject: string;
                createdAt: string;
                showUrl: string;
            };
            export type AdminAuditTypeData = {
                value: string;
                label: string;
            };
            export type AdminAuditValueData = {
                text: string;
                href: string | null;
                kind: string;
            };
            export type AdminBanAppealData = {
                id: number;
                status: App.Domains.BanAppeals.Data.BanAppealStatus | null;
                email: string | null;
                minecraft_uuid: string | null;
                date_of_ban: string | null;
                ban_reason: string | null;
                unban_reason: string | null;
                decided_at: string | null;
                decision_note: string | null;
                account?: App.Http.Data.AdminAccountData | null;
                game_player_ban?: App.Http.Data.AdminGamePlayerBanData | null;
                decider_player?: App.Http.Data.MinecraftPlayerData | null;
                created_at: string | null;
            };
            export type AdminBuilderRankApplicationData = {
                id: number;
                account_id: number;
                minecraft_alias: string;
                current_builder_rank: string;
                build_location: string;
                build_description: string;
                additional_notes: string | null;
                status: App.Domains.BuilderRankApplications.Data.ApplicationStatus;
                denied_reason: string | null;
                closed_at: string | null;
                created_at: string | null;
                updated_at: string | null;
                account?: App.Http.Data.AdminAccountData | null;
            };
            export type AdminCommandExecutionData = {
                id: string;
                commandRoot: string;
                commandInput: string | null;
                worldUuid: string | null;
                x: number | null;
                y: number | null;
                z: number | null;
                pitch: number | null;
                yaw: number | null;
                actorType: string;
                wasOp: boolean;
                outcome: string | null;
                createdAt: string;
            };
            export type AdminDiscordAccountData = {
                provider_user_id: string;
                username: string | null;
            };
            export type AdminDonationData = {
                id: number;
                account_id: number | null;
                amount: number;
                created_at: string | null;
                updated_at: string | null;
                account?: App.Http.Data.AdminAccountData | null;
                payment?: App.Http.Data.AdminPaymentData | null;
            };
            export type AdminDonationPerkData = {
                id: number;
                account_id: number;
                donation_id: number;
                donation_tier_id: number | null;
                is_active: boolean;
                expires_at: string | null;
                account_username: string | null;
                donation_tier_name: string | null;
            };
            export type AdminEmailChangeData = {
                id: number;
                account_id: number;
                token: string;
                email: string;
                created_at: string | null;
                updated_at: string | null;
                expires_at: string;
            };
            export type AdminGameIPBanData = {
                id: number;
                banner_player_id: number | null;
                unbanner_player_id: number | null;
                ip_address: string;
                reason: string | null;
                created_at: string | null;
                updated_at: string | null;
                unbanned_at: string | null;
                unban_type: App.Domains.Bans.Data.UnbanType | null;
                banner_player?: App.Http.Data.MinecraftPlayerData | null;
                unbanner_player?: App.Http.Data.MinecraftPlayerData | null;
            };
            export type AdminGamePlayerBanData = {
                id: number;
                banned_player_id: number;
                banned_alias_at_time: string | null;
                banner_player_id: number | null;
                reason: string | null;
                additional_info: string | null;
                expires_at: string | null;
                created_at: string | null;
                updated_at: string | null;
                unbanned_at: string | null;
                unbanner_player_id: number | null;
                unban_type: App.Domains.Bans.Data.UnbanType | null;
                banned_player: App.Http.Data.MinecraftPlayerData;
                banner_player?: App.Http.Data.MinecraftPlayerData | null;
                unbanner_player?: App.Http.Data.MinecraftPlayerData | null;
            };
            export type AdminMinecraftPlayerReferenceData = {
                id: number;
                alias: string | null;
            };
            export type AdminPaymentData = {
                payment_id: number;
                paid_currency: string;
                paid_unit_amount: number;
                original_currency: string;
                original_unit_amount: number;
                unit_quantity: number;
                created_at: string | null;
                updated_at: string | null;
            };
            export type AdminPermissionData = {
                id: number;
                name: string;
            };
            export type AdminPlayerOpElevationData = {
                id: number;
                player: App.Http.Data.AdminMinecraftPlayerReferenceData;
                reason: string;
                startedAt: string;
                endedAt: string;
                isActive: boolean;
                grantor: string | null;
                showUrl: string;
            };
            export type AdminPlayerReportData = {
                id: number;
                reporter_name: string;
                reporter_contact: string;
                reporter_email: string | null;
                reporter_account: string | null;
                reported_player_name: string;
                subject: string;
                details: string;
                visibility: string;
                status: string;
                completion_message: string | null;
                resolved_at: string | null;
                assignees: {
                    id: number;
                    name: string;
                    alias: string | null;
                    uuid: string | null;
                }[];
                attachments: {
                    id: number;
                    name: string;
                    url: string;
                    mime_type: string;
                    preview_url: string | null;
                }[];
                created_at: string;
            };
            export type AdminPlayerWarningData = {
                id: number;
                warned_player_id: number;
                warner_player_id: number;
                reason: string;
                additional_info: string | null;
                weight: number;
                is_acknowledged: boolean;
                acknowledged_at: string | null;
                created_at: string | null;
                updated_at: string | null;
                warned_player: App.Http.Data.MinecraftPlayerData;
                warner_player: App.Http.Data.MinecraftPlayerData;
            };
            export type AdminRoleData = {
                id: number;
                name: string;
                alias: string | null;
                is_default: boolean;
                is_admin: boolean;
                minecraft_name: string | null;
                minecraft_display_name: string | null;
                minecraft_hover_text: string | null;
                display_priority: number | null;
                role_type: string | null;
                additional_homes: number | null;
                accounts_count?: number | null;
                permissions_count?: number | null;
                permission_names?: string[] | null;
            };
            export type AdminSecurityAlertData = {
                id: string;
                event_id: string;
                severity: string;
                status: string;
                type: string;
                detector: string;
                occurred_at: string;
                player: { uuid: string | null; name: string | null } | null;
                title: string;
                description: string;
                deduplication_key: string;
                evidence: Record<string, JsonValue>;
                occurrence_count: number;
                first_seen_at: string;
                last_seen_at: string;
                closed_at: string | null;
                closed_by_name: string | null;
                resolution_reason: string | null;
                assignee: { id: number; name: string } | null;
                activities: Array<{
                    id: number;
                    action: string;
                    note: string | null;
                    is_own: boolean;
                    actor: string | null;
                    metadata: Record<string, JsonValue> | null;
                    created_at: string;
                }>;
            };
            export type AdminSecurityAlertListData = {
                id: string;
                severity: string;
                status: string;
                type: string;
                player_name: string | null;
                player_uuid: string | null;
                first_seen_at: string;
                last_seen_at: string;
                occurrence_count: number;
                assigned_to: number | null;
                assignee_name: string | null;
            };
            export type AdminServerData = {
                id: number;
                name: string;
                ip: string;
                ip_alias: string | null;
                port: string | null;
                web_port: string | null;
                created_at: string | null;
                updated_at: string | null;
            };
            export type AdminServerTokenData = {
                id: number;
                token: string;
                description: string | null;
                allowed_ips: string | null;
                server_id: number;
                created_at: string | null;
                updated_at: string | null;
            };
            export type AdminSharedPagePropsData = {
                account?: App.Http.Data.AdminAccountSummaryData | null;
                success?: string | null;
                pending_appeals?: number | null;
                pending_build_rank_apps?: number | null;
                pending_player_reports?: number | null;
                pending_security_alerts?: number | null;
                is_admin: boolean;
                permissions: string[] | null;
            };
            export type ManageHomeRecentActivityData = {
                id: string;
                actor: string;
                avatarUuid: string | null;
                action: string;
                event: string;
                subject: string;
                createdAt: string;
                when: string;
            };
            export type MinecraftBuildData = {
                id: number;
                player_id: number;
                name: string;
                description: string | null;
                lore: string | null;
                votes: number;
                world: string;
                x: number;
                y: number;
                z: number;
                pitch: string;
                yaw: string;
                created_at: string | null;
                updated_at: string | null;
                player?: App.Http.Data.MinecraftPlayerData | null;
            };
            export type MinecraftConfigApiData = {
                id: number | null;
                config: object | null;
                version: number | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type MinecraftConfigPageData = {
                version: number;
                config: JsonValue;
                created_at: string;
                updated_at: string;
            };
            export type MinecraftConnectionAuthData = {
                bans: App.Http.Data.MinecraftConnectionBansData | null;
                player: App.Http.Data.MinecraftConnectionPlayerData | null;
            };
            export type MinecraftConnectionBadgeData = {
                display_name: string;
                unicode_icon: string;
            };
            export type MinecraftConnectionBansData = {
                uuid: App.Http.Data.MinecraftPlayerBanData | null;
                ip: undefined | null;
            };
            export type MinecraftConnectionPlayerData = {
                roles: App.Http.Data.MinecraftConnectionRoleData[];
                badges: App.Http.Data.MinecraftConnectionBadgeData[];
                account: undefined | null;
                player: undefined;
                elevation: undefined | null;
            };
            export type MinecraftConnectionRoleData = {
                id: number;
                name: string;
                minecraft_name: string | null;
                minecraft_hover_text: string | null;
                minecraft_display_name: string | null;
                role_type: string | null;
                display_priority: number | null;
            };
            export type MinecraftHomeData = {
                id: number;
                player_id: number;
                name: string;
                world: string;
                x: number;
                y: number;
                z: number;
                pitch: string;
                yaw: string;
                created_at: string | null;
                updated_at: string | null;
                player?: App.Http.Data.MinecraftPlayerData | null;
            };
            export type MinecraftPlayerBanData = {
                id: number;
                banned_player_id: number;
                banned_alias_at_time: string;
                banner_player_id: number | null;
                reason: string | null;
                additional_info: string | null;
                expires_at: string | null;
                created_at: string | null;
                updated_at: string | null;
                unbanned_at: string | null;
                unbanner_player_id: number | null;
                unban_type: string | null;
            };
            export type MinecraftPlayerData = {
                id: number;
                uuid: string;
                alias: string | null;
                nickname: string | null;
                muted: number;
                connection_flagged: boolean;
                walk_speed: number;
                fly_speed: number;
                teleport_mode: App.Domains.Players.Data.TeleportMode | null;
                move_mode: App.Domains.Players.Data.MoveMode | null;
                last_location_world_uuid: string | null;
                last_location_x: number | null;
                last_location_y: number | null;
                last_location_z: number | null;
                last_location_pitch: number | null;
                last_location_yaw: number | null;
                sessions: number;
                votes_count?: number;
                play_time: number;
                afk_time: number;
                blocks_placed: number;
                blocks_destroyed: number;
                blocks_travelled: number;
                deaths: number;
                mob_kills: number;
                player_kills: number;
                account_id: number | null;
                last_seen_at: string | null;
                last_connected_at: string | null;
                created_at: string | null;
                updated_at: string | null;
                account?: App.Http.Data.AdminAccountData | null;
            };
            export type MinecraftPlayerIpData = {
                id: number;
                player_id: number;
                ip: string;
                times_connected: number;
                created_at: string | null;
                updated_at: string | null;
            };
            export type MinecraftPlayerSessionData = {
                id: number;
                player_id: number;
                seconds: number;
                starts_at: string;
                ends_at: string;
            };
            export type MinecraftPlayerStatsData = {
                afk_time?: number;
                blocks_placed?: number;
                blocks_destroyed?: number;
                blocks_travelled?: number;
                deaths?: number;
                mob_kills?: number;
                player_kills?: number;
            };
            export type MinecraftWarpData = {
                id: number;
                name: string;
                world: string;
                x: number;
                y: number;
                z: number;
                pitch: string;
                yaw: string;
                created_at: string | null;
                updated_at: string | null;
            };
            export type PlayerMailApiData = {
                id: number;
                category: App.Domains.PlayerMail.Data.MailCategory;
                sender: string;
                subject: string;
                body: string;
                read_at: string | null;
                received_at: string | null;
            };
            export type PlayerMailBroadcastPageData = {
                id: number;
                subject: string;
                body: string;
                sender: string;
                status: App.Domains.PlayerMail.Data.PlayerMailBroadcastStatus;
                recipients_count: number;
                created_at: string;
                started_at: string | null;
                completed_at: string | null;
            };
            export type PlayerMailBroadcastSummaryData = {
                id: number;
                subject: string;
                sender: string;
                recipients_count: number;
                status: App.Domains.PlayerMail.Data.PlayerMailBroadcastStatus;
                created_at: string;
            };
            export type PlayerMailComposePageData = {
                recipientCount: number;
                sender: string;
            };
            export type PlayerMailInboxData = {
                id: number;
                category: App.Domains.PlayerMail.Data.MailCategory;
                sender: string;
                subject: string;
                read_at: string | null;
                received_at: string | null;
            };
        }
        export namespace Routes {
            export type RoutesApi =
                | "version"
                | "v3."
                | "discord."
                | "users.roles"
                | "players.mail."
                | "index"
                | "store"
                | "unread-count"
                | "show"
                | "read"
                | "unread"
                | "destroy";
            export type RoutesWebAdmin =
                | "auditing.index"
                | "auditing.activity.audit.show"
                | "auditing.command-executions.index"
                | "auditing.background-jobs.runs"
                | "auditing.background-jobs.show"
                | "auditing.activity"
                | "auditing.activity.index"
                | "manage.index"
                | "manage.accounts.show"
                | "manage.accounts"
                | "manage.badges.index"
                | "manage.discord-role-mappings.index"
                | "manage.donation-perks.edit"
                | "manage.donation-perks"
                | "manage.donation-perks.index"
                | "manage.donations.index"
                | "manage.donations.show"
                | "manage.homes.index"
                | "manage.ip-bans.index"
                | "manage.minecraft.config.create"
                | "manage.minecraft.config.store"
                | "manage.minecraft.warps"
                | "manage.minecraft.warps.index"
                | "manage.passport-clients.edit"
                | "manage.passport-clients"
                | "manage.passport-clients.index"
                | "manage.permissions.index"
                | "manage.player-bans.index"
                | "manage.player-bans"
                | "manage.player-mail.index"
                | "manage.player-mail.show"
                | "manage.players.show"
                | "manage.roles.index"
                | "manage.server-tokens.index"
                | "manage.servers.index"
                | "manage.warnings.index"
                | "review.index"
                | "review.ban-appeals"
                | "review.ban-appeals.show"
                | "review.builder-ranks.show"
                | "review.builder-ranks."
                | "review.player-reports.index"
                | "review.player-reports.show"
                | "review.security-alerts.show"
                | "auditing.background-jobs.index"
                | "auditing.background-jobs.retry"
                | "auditing.background-jobs.scheduled-tasks.queue"
                | "auditing.background-jobs.scheduled-tasks.run"
                | "auditing.item-content-audits.index"
                | "auditing.op-elevations.index"
                | "auditing.op-elevations.show"
                | "manage.accounts.discord.destroy"
                | "manage.accounts.discord.sync"
                | "manage.accounts.edit"
                | "manage.accounts.index"
                | "manage.players"
                | "manage.accounts.store"
                | "manage.accounts.update"
                | "manage.badges.accounts"
                | "manage.badges.edit"
                | "manage.badges"
                | "manage.discord-role-mappings.destroy"
                | "manage.discord-role-mappings.store"
                | "manage.discord-role-mappings.update"
                | "manage.donations.edit"
                | "manage.donations"
                | "manage.donation-perks.create"
                | "manage.donation-perks.destroy"
                | "manage.donation-perks.store"
                | "manage.donation-perks.update"
                | "manage.ip-bans.edit"
                | "manage.ip-bans"
                | "manage.minecraft.warps.edit"
                | "manage.passport-clients.create"
                | "manage.passport-clients.destroy"
                | "manage.passport-clients.regenerate-secret"
                | "manage.passport-clients.store"
                | "manage.passport-clients.update"
                | "manage.players.edit"
                | "manage.players.index"
                | "manage.players.update"
                | "manage.player-bans.edit"
                | "manage.player-mail.broadcasts.store"
                | "manage.player-mail.create"
                | "manage.player-mail.store"
                | "manage.servers.edit"
                | "manage.servers"
                | "manage.server-tokens.edit"
                | "manage.server-tokens"
                | "manage.warnings.edit"
                | "manage.warnings"
                | "manage.accounts.activate.destroy"
                | "manage.accounts.activate.send"
                | "manage.accounts.activate.update"
                | "manage.accounts.badges.index"
                | "manage.accounts.badges.update"
                | "manage.accounts.ban-appeals.index"
                | "manage.accounts.builder-ranks.index"
                | "manage.accounts.email-change.approve"
                | "manage.accounts.mfa.destroy"
                | "manage.accounts.player.destroy"
                | "manage.accounts.players.create"
                | "manage.accounts.players.destroy"
                | "manage.accounts.players.store"
                | "manage.accounts.roles.index"
                | "manage.accounts.roles.update"
                | "manage.homes.create"
                | "manage.homes.destroy"
                | "manage.homes.edit"
                | "manage.homes.store"
                | "manage.homes.update"
                | "manage.permissions.create"
                | "manage.permissions.destroy"
                | "manage.permissions.edit"
                | "manage.permissions.store"
                | "manage.permissions.update"
                | "manage.players.alias.refresh"
                | "manage.players.audits.index"
                | "manage.players.bans.index"
                | "manage.players.connection-flagged.update"
                | "manage.players.homes.index"
                | "manage.players.ips.index"
                | "manage.players.sessions.index"
                | "manage.players.warnings.index"
                | "manage.roles.accounts.index"
                | "manage.roles.create"
                | "manage.roles.destroy"
                | "manage.roles.edit"
                | "manage.roles.permissions.index"
                | "manage.roles.permissions.update"
                | "manage.roles.store"
                | "manage.roles.update"
                | "review.ban-appeals.index"
                | "review.player-reports.assignable-accounts.search"
                | "review.player-reports.assignees.self"
                | "review.player-reports.assignees.update"
                | "review.player-reports.attachments.download"
                | "review.player-reports.attachments.preview"
                | "review.player-reports.complete"
                | "review.player-reports.destroy"
                | "review.player-reports.visibility.update"
                | "review.security-alerts.assign-self"
                | "review.security-alerts.close"
                | "review.security-alerts.index"
                | "review.security-alerts.investigate"
                | "review.security-alerts.notes.destroy"
                | "review.security-alerts.notes.store"
                | "review.security-alerts.reopen"
                | "review.security-alerts.unassign";
            export type RoutesWebFront =
                | "front.home"
                | "front.instagram.image"
                | "front.connect"
                | "front.maps"
                | "front.profile.show"
                | "report"
                | "report.submit"
                | "front.contact"
                | "front.contact.submit"
                | "front.donate"
                | "front.donations.checkout"
                | "front.donate.success"
                | "front.rank-up"
                | "front.rank-up.submit"
                | "front.rank-up.status"
                | "front.appeal"
                | "front.appeal.search"
                | "front.appeal.form"
                | "front.appeal.form.submit"
                | "front.appeal.form.prefilled"
                | "front.appeal.show"
                | "front.banlist"
                | "front.bans.details"
                | "front.appeal.create"
                | "front.appeal.submit"
                | "front.login"
                | "front.login.submit"
                | "front.oidc.reauth"
                | "front.oidc.reauth.submit"
                | "front.logout"
                | "front.password.confirm"
                | "front.password.confirm.submit"
                | "front.login.mfa"
                | "front.login.mfa.submit"
                | "front.login.mfa-recover"
                | "front.login.mfa-recover.submit"
                | "front.password-reset.create"
                | "front.password-reset.store"
                | "front.password-reset.edit"
                | "front.password-reset.update"
                | "front.register"
                | "front.register.submit"
                | "front.activate"
                | "front.activate.verify"
                | "front.activate.resend"
                | "front.account.settings"
                | "front.account.profile"
                | "front.account.donations"
                | "front.account.records"
                | "front.account.games"
                | "front.account.games.delete"
                | "front.account.settings.discord"
                | "front.account.settings.discord.connect"
                | "front.account.settings.discord.callback"
                | "front.account.settings.discord.unlink"
                | "front.account.settings.discord.sync"
                | "front.account.settings.username"
                | "front.account.settings.username.store"
                | "front.account.settings.password"
                | "front.account.settings.password.store"
                | "front.account.settings.email"
                | "front.account.settings.email.verify"
                | "front.account.settings.email.update"
                | "front.account.settings.mfa"
                | "front.account.settings.mfa.start"
                | "front.account.settings.mfa.setup"
                | "front.account.settings.mfa.finish"
                | "front.account.settings.mfa.disable"
                | "front.account.settings.mfa.disable.confirm"
                | "front.account.settings.mfa.reset-backup"
                | "front.account.settings.mfa.reset-backup.confirm"
                | "front.account.settings.billing";
            export type RoutesWebRedirects =
                | "terms"
                | "privacy"
                | "wiki"
                | "portal"
                | "staff-apply"
                | "rules"
                | "ranks"
                | "staff"
                | "vote"
                | "map-archive";
            export type RoutesWebTests = "test-signed";
        }
    }
}
declare namespace Illuminate {
    export type CursorPaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            path: string;
            per_page: number;
            next_cursor: string | null;
            next_page_url: string | null;
            prev_cursor: string | null;
            prev_page_url: string | null;
        };
    };
    export type CursorPaginatorInterface<TKey, TValue> =
        Illuminate.CursorPaginator<TKey, TValue>;
    export type LengthAwarePaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            total: number;
            current_page: number;
            first_page_url: string;
            from: number | null;
            last_page: number;
            last_page_url: string;
            next_page_url: string | null;
            path: string;
            per_page: number;
            prev_page_url: string | null;
            to: number | null;
        };
    };
    export type LengthAwarePaginatorInterface<TKey, TValue> =
        Illuminate.LengthAwarePaginator<TKey, TValue>;
}
declare namespace Spatie {
    export namespace LaravelData {
        export type CursorPaginatedDataCollection<TKey, TValue> =
            Illuminate.CursorPaginator<TKey, TValue>;
        export type PaginatedDataCollection<TKey, TValue> =
            Illuminate.LengthAwarePaginator<TKey, TValue>;
    }
}
