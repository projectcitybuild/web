<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_content_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('server_id')->constrained()->restrictOnDelete();
            $table->char('content_hash', 64);
            $table->string('content_type', 32);
            $table->longText('content')->nullable();
            $table->dateTime('last_seen_at', 6);
            $table->unsignedBigInteger('occurrence_count')->default(0);
            $table->string('scan_status', 16)->default('pending');
            $table->json('findings')->nullable();
            $table->string('severity', 16)->nullable();
            $table->dateTime('content_expires_at', 6)->nullable();
            $table->dateTime('body_expired_at', 6)->nullable();
            $table->timestamps(6);

            $table->unique(['server_id', 'content_hash', 'content_type']);
            $table->index(['scan_status', 'last_seen_at']);
            $table->index('content_expires_at');
        });

        Schema::table('item_content_audits', function (Blueprint $table) {
            $table->uuid('content_version_id')->nullable();
            $table->string('object_type', 32)->nullable();
            $table->uuid('security_alert_id')->nullable();
            $table->index(['content_version_id', 'created_at']);
            $table->index('security_alert_id');
        });

        $securityAlertByAuditId = [];
        foreach (
            DB::table('security_alerts')
                ->where('detector', 'item_content.local_rules')
                ->get(['id', 'evidence']) as $alert
        ) {
            $evidence = json_decode($alert->evidence, true);
            if (is_array($evidence) && is_string($evidence['audit_id'] ?? null)) {
                $securityAlertByAuditId[$evidence['audit_id']] = $alert->id;
            }
        }

        DB::table('item_content_audits')
            ->orderBy('id')
            ->chunkById(500, function ($audits) use ($securityAlertByAuditId): void {
                foreach ($audits as $audit) {
                    $contentHash = hash('sha256', $audit->content);
                    $version = DB::table('item_content_versions')
                        ->where('server_id', $audit->server_id)
                        ->where('content_hash', $contentHash)
                        ->where('content_type', $audit->content_type)
                        ->first();

                    if ($version === null) {
                        $versionId = (string) Str::uuid();
                        $createdAt = CarbonImmutable::parse($audit->created_at);
                        $status = $audit->scan_status;
                        $retentionKey = $status === 'flagged'
                            ? 'flagged_content_days'
                            : 'clean_content_days';
                        $expiry = in_array($status, ['clean', 'flagged'], true)
                            ? $createdAt->addDays(max(0, (int) config(
                                "item_content_moderation.retention.{$retentionKey}",
                                $status === 'flagged' ? 180 : 14,
                            )))
                            : null;

                        DB::table('item_content_versions')->insert([
                            'id' => $versionId,
                            'server_id' => $audit->server_id,
                            'content_hash' => $contentHash,
                            'content_type' => $audit->content_type,
                            'content' => $audit->content,
                            'created_at' => $createdAt,
                            'last_seen_at' => $createdAt,
                            'occurrence_count' => 1,
                            'scan_status' => $status,
                            'findings' => $audit->findings ?? '[]',
                            'severity' => $audit->severity,
                            'content_expires_at' => $expiry,
                            'body_expired_at' => null,
                            'updated_at' => $createdAt,
                        ]);
                    } else {
                        $createdAt = min($version->created_at, $audit->created_at);
                        $lastSeenAt = max($version->last_seen_at, $audit->created_at);
                        $status = $version->scan_status;
                        $findings = $version->findings ?? '[]';
                        $severity = $version->severity;

                        if ($this->scanStatusPriority($audit->scan_status) > $this->scanStatusPriority($status)) {
                            $status = $audit->scan_status;
                            $findings = $audit->findings ?? '[]';
                            $severity = $audit->severity;
                        }

                        $retentionKey = $status === 'flagged'
                            ? 'flagged_content_days'
                            : 'clean_content_days';
                        $expiry = in_array($status, ['clean', 'flagged'], true)
                            ? CarbonImmutable::parse($lastSeenAt)->addDays(max(0, (int) config(
                                "item_content_moderation.retention.{$retentionKey}",
                                $status === 'flagged' ? 180 : 14,
                            )))
                            : null;

                        DB::table('item_content_versions')
                            ->where('id', $version->id)
                            ->update([
                                'created_at' => $createdAt,
                                'last_seen_at' => $lastSeenAt,
                                'occurrence_count' => $version->occurrence_count + 1,
                                'scan_status' => $status,
                                'findings' => $findings,
                                'severity' => $severity,
                                'content_expires_at' => $expiry,
                                'updated_at' => $lastSeenAt,
                            ]);
                        $versionId = $version->id;
                    }

                    DB::table('item_content_audits')
                        ->where('id', $audit->id)
                        ->update([
                            'content_version_id' => $versionId,
                            'object_type' => $audit->content_type,
                            'security_alert_id' => $securityAlertByAuditId[$audit->id] ?? null,
                        ]);

                    $securityAlertId = $securityAlertByAuditId[$audit->id] ?? null;
                    if ($securityAlertId !== null) {
                        $alert = DB::table('security_alerts')->where('id', $securityAlertId)->first();
                        $evidence = json_decode($alert->evidence ?? '[]', true);
                        if (is_array($evidence)) {
                            $evidence['content_version_id'] = $versionId;
                            $evidence['content_hash'] = $contentHash;
                            $evidence['content_type'] = $audit->content_type;
                            DB::table('security_alerts')
                                ->where('id', $securityAlertId)
                                ->update([
                                    'evidence' => json_encode(
                                        $evidence,
                                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
                                    ),
                                ]);
                        }
                    }
                }
            });

        Schema::table('item_content_audits', function (Blueprint $table) {
            $table->foreign('content_version_id')
                ->references('id')
                ->on('item_content_versions')
                ->restrictOnDelete();
            $table->foreign('security_alert_id')
                ->references('id')
                ->on('security_alerts')
                ->nullOnDelete();
            $table->uuid('content_version_id')->nullable(false)->change();
            $table->string('object_type', 32)->nullable(false)->change();
            $table->dropIndex(['scan_status']);
            $table->dropColumn(['content', 'content_type', 'scan_status', 'findings', 'severity']);
        });
    }

    public function down(): void
    {
        if (DB::table('item_content_versions')->whereNull('content')->exists()) {
            throw new RuntimeException('Cannot restore item content audit rows after content bodies have expired.');
        }

        Schema::table('item_content_audits', function (Blueprint $table) {
            $table->string('content_type', 32)->nullable();
            $table->longText('content')->nullable();
            $table->string('scan_status', 16)->default('pending');
            $table->json('findings')->nullable();
            $table->string('severity', 16)->nullable();
        });

        DB::table('item_content_audits as audits')
            ->join('item_content_versions as versions', 'versions.id', '=', 'audits.content_version_id')
            ->select([
                'audits.id as audit_id',
                'versions.content_type',
                'versions.content',
                'versions.scan_status',
                'versions.findings',
                'versions.severity',
            ])
            ->orderBy('audits.id')
            ->chunkById(500, function ($audits): void {
                foreach ($audits as $audit) {
                    DB::table('item_content_audits')
                        ->where('id', $audit->audit_id)
                        ->update([
                            'content_type' => $audit->content_type,
                            'content' => $audit->content ?? '',
                            'scan_status' => $audit->scan_status,
                            'findings' => $audit->findings,
                            'severity' => $audit->severity,
                        ]);
                }
            }, 'audits.id', 'audit_id');

        Schema::table('item_content_audits', function (Blueprint $table) {
            $table->dropForeign(['content_version_id']);
            $table->dropForeign(['security_alert_id']);
            $table->dropIndex(['content_version_id', 'created_at']);
            $table->dropIndex(['security_alert_id']);
            $table->dropColumn(['content_version_id', 'object_type', 'security_alert_id']);
            $table->string('content_type', 32)->nullable(false)->change();
            $table->longText('content')->nullable(false)->change();
            $table->index('scan_status');
        });

        foreach (
            DB::table('security_alerts')
                ->where('detector', 'item_content.local_rules')
                ->get(['id', 'evidence']) as $alert
        ) {
            $evidence = json_decode($alert->evidence, true);
            if (! is_array($evidence)) {
                continue;
            }

            unset($evidence['content_version_id'], $evidence['content_hash'], $evidence['content_type']);
            DB::table('security_alerts')
                ->where('id', $alert->id)
                ->update([
                    'evidence' => json_encode(
                        $evidence,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
                    ),
                ]);
        }

        Schema::dropIfExists('item_content_versions');
    }

    private function scanStatusPriority(string $status): int
    {
        return match ($status) {
            'flagged' => 4,
            'clean' => 3,
            'failed' => 2,
            default => 1,
        };
    }
};
