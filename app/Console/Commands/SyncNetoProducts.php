<?php

namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;



class SyncNetoProducts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:neto-products {--full-log : Show full logging output (skips, unchanged, diffs)}';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */

    public function handle()
    {
        $startTime = now();
        $reducedLog = !$this->option('full-log');
        $threshold = config('shipping.surcharge_threshold');
        $percentage = config('shipping.surcharge_percentage');

        // Create sync run record.
        $syncRun = \App\Models\NetoSyncRun::create([
            'started_at' => $startTime,
            'status' => 'running',
            'dso_items_received' => 0,
            'dso_inserted' => 0,
            'dso_updated' => 0,
            'dso_unchanged' => 0,
            'dso_skipped' => 0,
            'dso_failed' => 0,
        ]);

        $this->info("Started syncing at: " . $startTime->format('Y-m-d H:i:s'));
        \Log::channel('neto')->info("Started syncing at: " . $startTime->format('Y-m-d H:i:s'));

        $client = new \GuzzleHttp\Client();

        $this->info("Fetching items from Neto...");
        \Log::channel('neto')->info("Fetching items from Neto...");

        $receivedSkus = [];

        $totalInserted = 0;
        $totalUpdated = 0;
        $totalUnchanged = 0;
        $totalSkipped = 0;
        $totalFailed = 0;
        $totalReceived = 0;
        $totalAuditFailed = 0;
        // Approved dropship-only counters.
        $totalDsoInserted = 0;
        $totalDsoUpdated = 0;
        $totalDsoUnchanged = 0;
        $totalDsoSkipped = 0;
        $totalDsoFailed = 0;
        $totalDsoReceived = 0;

        try {
            $outputSelector = [
                "ID", "Misc15", "Misc24", "Misc25", "Misc11", "Misc41", "Misc31",
                "SKU", "Brand", "Name", "Approved", "IsActive", "Visible",
                "AvailableSellQuantity", "ShippingWeight",
                "ShippingLength", "ShippingWidth", "ShippingHeight",
                "Images", "ImagesURL"
            ];

            $fetchItems = function ($isActive) use ($client, $outputSelector) {
                $response = $client->post(config('services.neto.url'), [
                    'headers' => [
                        'NETOAPI_ACTION' => 'GetItem',
                        'NETOAPI_KEY' => config('services.neto.key'),
                        'NETOAPI_USERNAME' => config('services.neto.username'),
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ],
                    'json' => [
                        'Filter' => [
                            'IsActive' => $isActive,
                            'OutputSelector' => $outputSelector,
                            'Limit' => 8888,
                        ]
                    ]
                ]);

                $responseData = json_decode(
                    $response->getBody()->getContents(),
                    true
                );

                if (
                    !is_array($responseData) ||
                    !isset($responseData['Item']) ||
                    !is_array($responseData['Item'])
                ) {
                    throw new \UnexpectedValueException(
                        'Invalid or missing Item collection in Neto response for IsActive: ' .
                        ($isActive ? 'true' : 'false')
                    );
                }

                if (
                    isset($responseData['Ack']) &&
                    $responseData['Ack'] !== 'Success'
                ) {
                    throw new \UnexpectedValueException(
                        'Neto API returned an unsuccessful response for IsActive: ' .
                        ($isActive ? 'true' : 'false')
                    );
                }

                return $responseData['Item'];
            };

            // Request 1: Active products
            $this->info("Fetching active products...");
            \Log::channel('neto')->info("Fetching active products...");

            $activeItems = $fetchItems(true);

            $this->info("Active products received: " . count($activeItems));
            \Log::channel('neto')->info(
                "Active products received: " . count($activeItems)
            );

            // Request 2: Inactive products
            $this->info("Fetching inactive products...");
            \Log::channel('neto')->info("Fetching inactive products...");

            $inactiveItems = $fetchItems(false);

            $this->info("Inactive products received: " . count($inactiveItems));
            \Log::channel('neto')->info(
                "Inactive products received: " . count($inactiveItems)
            );

            // Combine both collections and validate every product.
            $itemsBySku = [];

            foreach (array_merge($activeItems, $inactiveItems) as $item) {
                if (!is_array($item)) {
                    throw new \UnexpectedValueException(
                        'Invalid product record returned by Neto.'
                    );
                }

                $requiredFields = ['ID', 'SKU', 'Misc41', 'IsActive'];

                foreach ($requiredFields as $field) {
                    if (!array_key_exists($field, $item)) {
                        throw new \UnexpectedValueException(
                            "Neto response missing {$field} for SKU: " .
                            ($item['SKU'] ?? 'UNKNOWN')
                        );
                    }
                }

                $sku = strtoupper(trim((string) $item['SKU']));

                if ($sku === '') {
                    throw new \UnexpectedValueException(
                        'Neto returned a product with an empty SKU.'
                    );
                }

                if (isset($itemsBySku[$sku])) {
                    throw new \UnexpectedValueException(
                        "Duplicate SKU returned by Neto: {$sku}"
                    );
                }

                $itemsBySku[$sku] = $item;
            }

            $items = array_values($itemsBySku);

            if (empty($items)) {
                throw new \UnexpectedValueException(
                    'Neto returned zero products across both requests. Sync aborted to protect existing data.'
                );
            }

            $totalReceived = count($items);

            $this->info("Total unique products received: " . $totalReceived);
            \Log::channel('neto')->info(
                "Total unique products received: " . $totalReceived
            );

        } catch (\Throwable $e) {
            $totalFailed = 1;

            $syncRun->update([
                'finished_at' => now(),
                'status' => 'failed',
                'items_received' => $totalReceived,
                'failed' => $totalFailed,
                'error_message' => $e->getMessage(),
                'dso_items_received' => $totalDsoReceived,
                'dso_inserted' => $totalDsoInserted,
                'dso_updated' => $totalDsoUpdated,
                'dso_unchanged' => $totalDsoUnchanged,
                'dso_skipped' => $totalDsoSkipped,
                'dso_failed' => $totalDsoFailed,
            ]);

            \Log::channel('neto')->error(
                '❌ Neto sync failed: ' . $e->getMessage()
            );

            $this->error('❌ Failed to fetch and validate data from Neto.');

            return Command::FAILURE;
        }

        try {
            foreach ($items as $item) {

                $approved = filter_var(
                    $item['Approved'] ?? false,
                    FILTER_VALIDATE_BOOLEAN
                );

                $isActive = filter_var(
                    $item['IsActive'],
                    FILTER_VALIDATE_BOOLEAN
                );

                $sku = $item['SKU'] ?? 'UNKNOWN SKU';

                // Track every SKU returned by Neto, regardless of approval.
                $receivedSkus[] = $sku;

                // Calculate surcharge
                $rawPrice = $item['Misc11'] ?? '0';
                $cleanedPrice = floatval(str_replace([',', '$'], '', $rawPrice));
                $dropshipPrice = $cleanedPrice;

                $surcharge = 0;

                if ($dropshipPrice > $threshold) {
                    $surcharge = round(
                        $dropshipPrice * ($percentage / 100),
                        2
                    );
                }

                $rawDropship = trim((string) ($item['Misc24'] ?? ''));

                $dropship = strcasecmp($rawDropship, 'Yes') === 0
                    ? 'Yes'
                    : 'No';

                // Count only approved dropship products.
                $isDso = $approved && $dropship === 'Yes';

                if ($isDso) {
                    $totalDsoReceived++;
                }

                $data = [
                    'neto_id' => $item['ID'],
                    'name' => $item['Misc41'],
                    'brand' => $item['Brand'] ?? null,
                    'approved' => $approved,
                    'is_active' => $isActive,
                    'stock_status' => $item['Misc15'] ?? null,
                    'dropship' => $dropship,
                    'dropship_price' => $dropshipPrice,
                    'surcharge' => $surcharge,
                    'qty' => $item['AvailableSellQuantity'] ?? null,
                    'qty_buffer' => (int)($item['Misc31'] ?? 0),
                    'shipping_weight' => (
                    empty($item['Misc25']) || (int)$item['Misc25'] === 0
                        ? 5
                        : (int)$item['Misc25']
                    ),
                    'shipping_length' => $item['ShippingLength'] ?? null,
                    'shipping_width' => $item['ShippingWidth'] ?? null,
                    'shipping_height' => $item['ShippingHeight'] ?? null,
                    'images' => json_encode($item['Images'] ?? []),
                    'status' => 'active',
                    'status_reason' => null,
                ];

                $existing = \App\Models\NetoProduct::where('sku', $sku)->first();

                if (!$existing) {
                    \App\Models\NetoProduct::create(
                        array_merge(['sku' => $sku], $data)
                    );

                    $totalInserted++;

                    if ($isDso) {
                        $totalDsoInserted++;
                    }

                    $this->info("Inserted: $sku");
                    \Log::channel('neto')->info("Inserted: $sku");

                } else {
                    $currentData = $existing->only(array_keys($data));
                    $hasDiff = false;
                    $diffs = [];

                    foreach ($data as $key => $newValue) {
                        $oldValue = $currentData[$key] ?? null;

                        if ($key === 'images') {
                            if (
                                $this->normaliseJson($oldValue) !==
                                $this->normaliseJson($newValue)
                            ) {
                                $hasDiff = true;
                                $diffs[$key] = [
                                    'old' => $oldValue,
                                    'new' => $newValue
                                ];
                            }

                        } elseif (is_numeric($oldValue) && is_numeric($newValue)) {
                            if (floatval($oldValue) !== floatval($newValue)) {
                                $hasDiff = true;
                                $diffs[$key] = [
                                    'old' => $oldValue,
                                    'new' => $newValue
                                ];
                            }

                        } else {
                            if ((string)$oldValue !== (string)$newValue) {
                                $hasDiff = true;
                                $diffs[$key] = [
                                    'old' => $oldValue,
                                    'new' => $newValue
                                ];
                            }
                        }
                    }


                    if ($hasDiff) {
                        // Update the existing product first.
                        $existing->update($data);

                        $totalUpdated++;

                        if ($isDso) {
                            $totalDsoUpdated++;
                        }

                        $this->warn("Updated: $sku");
                        \Log::channel('neto')->warning("Updated: $sku");

                        // Record each changed field in the audit table.
                        try {
                            \Illuminate\Support\Facades\DB::transaction(function () use (
                                $diffs,
                                $existing,
                                $sku,
                                $syncRun
                            ) {
                                foreach ($diffs as $field => $values) {
                                    \App\Models\NetoProductAudit::create([
                                        'neto_product_id' => $existing->id,
                                        'neto_id' => $existing->neto_id,
                                        'sku' => $sku,
                                        'field' => $field,
                                        'old_value' => is_numeric($values['old'])
                                            ? $values['old'] + 0
                                            : $values['old'],

                                        'new_value' => is_numeric($values['new'])
                                            ? $values['new'] + 0
                                            : $values['new'],
                                        'event_type' => 'updated',
                                        'sync_run_id' => $syncRun->id,
                                        'created_at' => now(),
                                    ]);
                                }
                            });
                        } catch (\Throwable $auditException) {
                            $totalAuditFailed++;

                            // Audit failures must not interrupt the product sync.
                            \Log::channel('neto')->error(
                                "Audit recording failed for SKU {$sku}: " .
                                $auditException->getMessage()
                            );

                            // Record the audit problem against this sync run.
                            try {
                                $syncRun->update([
                                    'error_message' => trim(
                                        ($syncRun->error_message
                                            ? $syncRun->error_message . "\n"
                                            : '') .
                                        "Audit recording failed for SKU {$sku}: " .
                                        $auditException->getMessage()
                                    ),
                                ]);
                            } catch (\Throwable $runException) {
                                \Log::channel('neto')->error(
                                    "Could not update sync run audit error: " .
                                    $runException->getMessage()
                                );
                            }
                        }

                        if (!$reducedLog) {
                            foreach ($diffs as $field => $values) {
                                $line = "    - $field: '{$values['old']}' => '{$values['new']}'";
                                $this->line($line);
                                \Log::channel('neto')->info($line);
                            }

                            $this->line('');
                        }

                    } else {
                        $totalUnchanged++;

                        if ($isDso) {
                            $totalDsoUnchanged++;
                        }

                        if (!$reducedLog) {
                            $this->line("No changes (duplicate): $sku");
                            \Log::channel('neto')->info("No changes (duplicate): $sku");
                        }
                    }

                }
            }

            $endTime = now();

            $summary = [
                "--------------------------------------",
                "**Neto Product Sync Summary**",
                "-- Inserted: $totalInserted",
                "-- Updated: $totalUpdated",
                "-- Unchanged: $totalUnchanged",
                "-- Skipped: $totalSkipped",
                "-- Failed: $totalFailed",
                "-- Audit Failures: $totalAuditFailed",
                "-- DSO Items Received: $totalDsoReceived",
                "-- DSO Inserted: $totalDsoInserted",
                "-- DSO Updated: $totalDsoUpdated",
                "-- DSO Unchanged: $totalDsoUnchanged",
                "-- DSO Skipped: $totalDsoSkipped",
                "-- DSO Failed: $totalDsoFailed",
                "-- Started: " . $startTime->format('Y-m-d H:i:s'),
                "-- Ended:   " . $endTime->format('Y-m-d H:i:s'),
                "--------------------------------------"
            ];

            foreach ($summary as $line) {
                $this->line($line);
                \Log::channel('neto')->info($line);
            }

            // Save product processing results before rebuilding the cache.
            $syncRun->update([
                'items_received' => $totalReceived,
                'inserted' => $totalInserted,
                'updated' => $totalUpdated,
                'unchanged' => $totalUnchanged,
                'skipped' => $totalSkipped,
                'failed' => $totalFailed,
                'dso_items_received' => $totalDsoReceived,
                'dso_inserted' => $totalDsoInserted,
                'dso_updated' => $totalDsoUpdated,
                'dso_unchanged' => $totalDsoUnchanged,
                'dso_skipped' => $totalDsoSkipped,
                'dso_failed' => $totalDsoFailed,
            ]);

            // Refresh cache
            \Log::channel('neto')->info("Rebuilding neto_products_cache...");

            // Build cache using lightweight database queries in chunks.
            $allProducts = [];

            \Illuminate\Support\Facades\DB::table('neto_products')
                ->select([
                    'sku',
                    'name',
                    'dropship_price',
                    'shipping_weight',
                    'qty',
                    'qty_buffer',
                    'updated_at',
                ])
                ->orderBy('id')
                ->chunk(500, function ($products) use (&$allProducts) {

                    foreach ($products as $product) {
                        $sku = strtoupper($product->sku);

                        $allProducts[$sku] = [
                            'sku' => $sku,
                            'name' => $product->name,
                            'dropship_price' => number_format(
                                $product->dropship_price ?? 0,
                                2,
                                '.',
                                ''
                            ),
                            'shipping_weight' => $product->shipping_weight,
                            'qty_available' => ($product->qty ?? 0) - ($product->qty_buffer ?? 0),
                            'qty_buffer' => $product->qty_buffer,
                            'updated_at' => $product->updated_at,
                        ];
                    }
                });

            // Store with timestamp
            $payload = [
                'last_refreshed_at' => now()->toDateTimeString(),
                'products' => $allProducts,
            ];

            Cache::put('neto_products_cache', $payload, now()->addHours(6));

            Cache::put(
                'neto_products_last_refreshed_at',
                now(),
                now()->addHours(6)
            );

            \Log::channel('neto')->info(
                "neto_products_cache refreshed. Total SKUs: " . count($allProducts)
            );

            \Log::channel('neto')->info(
                "Last refreshed at: " . $payload['last_refreshed_at']
            );

            \Log::channel('neto')->info(
                'Sample SKUs in cache: ' . implode(', ', array_slice(array_keys($allProducts), 0, 3))
            );

            Cache::forget('neto_products_all');

            // Mark sync run as completed.
            $syncRun->update([
                'finished_at' => now(),
                'status' => 'completed',
                'items_received' => $totalReceived,
                'inserted' => $totalInserted,
                'updated' => $totalUpdated,
                'unchanged' => $totalUnchanged,
                'skipped' => $totalSkipped,
                'failed' => $totalFailed,
                'dso_items_received' => $totalDsoReceived,
                'dso_inserted' => $totalDsoInserted,
                'dso_updated' => $totalDsoUpdated,
                'dso_unchanged' => $totalDsoUnchanged,
                'dso_skipped' => $totalDsoSkipped,
                'dso_failed' => $totalDsoFailed,
            ]);

            return Command::SUCCESS;

        } catch (\Throwable $e) {
            $totalFailed = 1;

            $syncRun->update([
                'finished_at' => now(),
                'status' => 'failed',
                'items_received' => $totalReceived,
                'inserted' => $totalInserted,
                'updated' => $totalUpdated,
                'unchanged' => $totalUnchanged,
                'skipped' => $totalSkipped,
                'failed' => $totalFailed,
                'error_message' => $e->getMessage(),
                'dso_items_received' => $totalDsoReceived,
                'dso_inserted' => $totalDsoInserted,
                'dso_updated' => $totalDsoUpdated,
                'dso_unchanged' => $totalDsoUnchanged,
                'dso_skipped' => $totalDsoSkipped,
                'dso_failed' => $totalDsoFailed,
            ]);

            \Log::channel('neto')->error(
                '❌ Neto sync processing failed: ' . $e->getMessage()
            );

            $this->error('❌ Neto sync processing failed: ' . $e->getMessage());

            return Command::FAILURE;
        }
    }



    private function normaliseJson($value)
    {
        $decoded = is_string($value)
            ? json_decode($value, true)
            : $value;

        if (!is_array($decoded)) {
            return $decoded;
        }

        foreach ($decoded as $key => $item) {
            $decoded[$key] = $this->normaliseJson($item);
        }

        if (!array_is_list($decoded)) {
            ksort($decoded);
        }

        return $decoded;
    }




    /**
     * Fix any products with dropship_price > threshold but null surcharge.
     */
    private function fixMissingSurcharges()
    {
        $threshold = config('shipping.surcharge_threshold');
        $percentage = config('shipping.surcharge_percentage');

        $toUpdate = \App\Models\NetoProduct::whereNull('surcharge')
            ->where('dropship_price', '>', $threshold)
            ->get();

        $count = 0;

        foreach ($toUpdate as $product) {
            $product->surcharge = round($product->dropship_price * ($percentage / 100), 2);
            $product->save();
            $count++;
        }

        if ($count > 0) {
            $this->info("✅ Fixed $count products with missing surcharge.");
            \Log::channel('neto')->info("✅ Fixed $count products with missing surcharge.");
        }
    }









}
