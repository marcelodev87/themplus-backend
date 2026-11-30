<?php

namespace App\Services;

use App\Helpers\AccountHelper;
use App\Helpers\MovementHelper;
use App\Helpers\RegisterHelper;
use App\Repositories\AccountRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\FinancialRepository;
use App\Repositories\MovementRepository;
use App\Rules\MovementRule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MovementService
{
    protected $rule;

    protected $repository;

    protected $accountRepository;

    protected $categoryRepository;

    protected $financialRepository;

    public function __construct(
        MovementRule $rule,
        MovementRepository $repository,
        AccountRepository $accountRepository,
        CategoryRepository $categoryRepository,
        FinancialRepository $financialRepository,
    ) {
        $this->rule = $rule;
        $this->repository = $repository;
        $this->accountRepository = $accountRepository;
        $this->categoryRepository = $categoryRepository;
        $this->financialRepository = $financialRepository;
    }

    public function create($request)
    {
        $this->rule->create($request);

        AccountHelper::openingBalance($request->input('account'), $request->input('category'));

        $fileUrl = null;

        if ($request->hasFile('file')) {
            $env = config('app.env');

            $folder = match ($env) {
                'local' => 'receipts-local',
                'development' => 'receipts-development',
                'production' => 'receipts-production',
                default => 'receipts',
            };

            $path = $request->file('file')->store($folder, 's3');

            $fileUrl = Storage::disk('s3')->url($path);
        }

        $programed = $request->input('programmed');
        $initialDate = Carbon::createFromFormat('d/m/Y', $request->input('date'))->startOfDay();

        $createdMovements = [];

        $financial = $this->financialRepository->getReports($request->user()->enterprise_id);
        for ($i = 0; $i <= $programed; $i++) {

            $month = $initialDate->month;
            $year = $initialDate->year;

            $exists = $financial->where('month', $month)->where('year', $year)->isNotEmpty();
            if ($exists) {
                throw new \Exception('Nos períodos de movimentações mencionados, contém períodos em que os relatórios ja foram entregues');
            }

            $data = [
                'type' => $request->input('type'),
                'value' => $request->input('value'),
                'date_movement' => $initialDate->format('Y-m-d'),
                'description' => $request->input('description'),
                'receipt' => $fileUrl,
                'category_id' => $request->input('category'),
                'member_id' => $request->input('type') !== 'entrada' ? null : $request->input('member'),
                'account_id' => $request->input('account'),
                'enterprise_id' => $request->user()->enterprise_id,
            ];

            $movement = $this->repository->create($data);
            if ($movement) {
                $createdMovements[] = $movement;
                $this->updateBalanceAccount($request->input('account'));
            }

            $initialDate->addMonth();
            $initialDate->endOfMonth();
        }

        return $createdMovements;
    }

    public function insert($request)
    {
        $this->rule->insert($request);

        $enterpriseId = $request->user()->enterprise_id;
        $createdMovements = [];
        $movementsArray = $request->input('movements', []);

        if (empty($movementsArray)) {
            return response()->json([]);
        }

        $periodGroups = [];

        foreach ($movementsArray as $index => $movementData) {

            if (empty($movementData['date'])) {
                continue;
            }

            try {
                $date = Carbon::createFromFormat('d/m/Y', $movementData['date'])->startOfDay();
            } catch (\Exception $e) {
                continue;
            }

            $key = $date->format('Y-m');
            $periodGroups[$key] = ($periodGroups[$key] ?? 0) + 1;
        }

        MovementHelper::allowCreateMovementBatch($enterpriseId, $periodGroups);

        foreach ($movementsArray as $index => $movementData) {

            $dateString = $movementData['date'] ?? null;
            if (! $dateString) {
                continue;
            }

            try {
                $dateCarbon = Carbon::createFromFormat('d/m/Y', $dateString)->startOfDay();
            } catch (\Exception $e) {
                continue;
            }

            $fileUrl = null;

            if ($request->hasFile("movements.$index.receipt")) {
                $file = $request->file("movements.$index.receipt");

                $folder = match (config('app.env')) {
                    'local' => 'receipts-local',
                    'development' => 'receipts-development',
                    'production' => 'receipts-production',
                    default => 'receipts',
                };

                $path = $file->store($folder, 's3');
                $fileUrl = Storage::disk('s3')->url($path);
            }

            $accountId = $movementData['account'] ?? null;
            $categoryId = $movementData['category'] ?? null;

            if ($accountId && $categoryId) {
                AccountHelper::openingBalance($accountId, $categoryId);
            }

            $data = [
                'type' => $movementData['type'] ?? null,
                'date_movement' => $dateCarbon,
                'value' => $movementData['value'] ?? null,
                'description' => $movementData['description'] ?? null,
                'receipt' => $fileUrl,
                'category_id' => $categoryId,
                'account_id' => $accountId,
                'enterprise_id' => $enterpriseId,
            ];

            $movement = $this->repository->create($data);

            if (! $movement) {
                continue;
            }

            $createdMovements[] = $movement;

            if ($accountId) {
                $this->updateBalanceAccount($accountId);
            }

            RegisterHelper::create(
                $request->user()->id,
                $enterpriseId,
                'insert',
                'movement',
                implode('|', [
                    $movement->value,
                    $movement->type,
                    optional($movement->account)->name,
                    optional($movement->account)->account_number,
                    optional($movement->account)->agency_number,
                    optional($movement->category)->name,
                    $movement->date_movement,
                ])
            );
        }

        return response()->json($createdMovements);
    }

    public function createTransfer($dataOut, $dataEntry)
    {

        $out = $this->repository->create($dataOut);
        $entry = $this->repository->create($dataEntry);
        if ($out && $entry) {
            $movementsOut = $this->repository->getAllByAccount($dataOut['account_id']);
            $movementsEntry = $this->repository->getAllByAccount($dataEntry['account_id']);

            $newValueAccountOut = $this->calculateValueAccount($movementsOut);
            $newValueAccountEntry = $this->calculateValueAccount($movementsEntry);

            $out = $this->accountRepository->updateBalance(
                $dataOut['account_id'],
                $newValueAccountOut
            );
            $entry = $this->accountRepository->updateBalance(
                $dataEntry['account_id'],
                $newValueAccountEntry
            );

            return ['out' => $out, 'entry' => $entry];
        }

        return null;
    }

    public function update($request)
    {
        $this->rule->update($request);
        $movement = $this->repository->findById($request->input('id'));

        $oldAccountId = $movement->account_id;
        $newAccountId = $request->input('account');

        if ($this->checkCategorySaldoInicial($movement->category_id)
            || $this->isDifferentAccounts($movement->account_id, $newAccountId)) {
            AccountHelper::openingBalance($newAccountId, $request->input('category'));
        }

        $initialDate = Carbon::createFromFormat('d-m-Y', $request->input('date'))->startOfDay();
        $financial = $this->financialRepository->getReports($request->user()->enterprise_id);

        $month = $initialDate->month;
        $year = $initialDate->year;

        $exists = $financial->where('month', $month)->where('year', $year)->isNotEmpty();
        if ($exists) {
            throw new \Exception('Nos períodos de movimentação mencionado, contém período em que os relatórios ja foram entregues');
        }

        $data = [
            'type' => $request->input('type'),
            'value' => $request->input('value'),
            'description' => $request->input('description'),
            'category_id' => $request->input('category'),
            'account_id' => $newAccountId,
            'member_id' => $request->input('type') !== 'entrada' ? null : $request->input('member'),
            'enterprise_id' => $request->user()->enterprise_id,
            'date_movement' => $initialDate->format('Y-m-d'),
        ];

        $data = $this->handleFileUpdate($request, $movement, $data);

        $movement = $this->repository->update($request->input('id'), $data);

        if ($movement) {
            if ($oldAccountId !== $newAccountId) {
                $this->updateBalanceAccount($oldAccountId);
            }

            return $this->updateBalanceAccount($newAccountId);
        }

        return null;
    }

    private function checkCategorySaldoInicial($categoryId)
    {
        $category = $this->categoryRepository->findById($categoryId);

        return $category->name !== 'Saldo inicial';
    }

    private function isDifferentAccounts($accountOld, $accountNew)
    {
        return $accountOld !== $accountNew;
    }

    public function updateMovementByCounter($request)
    {
        $this->rule->update($request);
        $movement = $this->repository->findById($request->input('id'));

        AccountHelper::openingBalance($request->input('account'), $request->input('category'));

        $data = [
            'value' => $request->input('value'),
            'description' => $request->input('description'),
        ];

        $movement = $this->repository->update($request->input('id'), $data);

        if ($movement) {
            return $this->updateBalanceAccount($request->input('account'));
        }

        return null;
    }

    private function handleFileUpdate($request, $movement, $data)
    {
        if ($request->input('file') === 'keep') {
            return $data;
        } elseif (! $request->hasFile('file')) {
            $data['receipt'] = null;
            if ($movement && $movement->receipt) {
                $oldFilePath = str_replace(config('filesystems.disks.s3.url').'/', '', $movement->receipt);
                if ($oldFilePath) {
                    Storage::disk('s3')->delete($oldFilePath);
                }
            }

            return $data;
        } else {
            if ($movement && $movement->receipt) {
                $oldFilePath = str_replace(config('filesystems.disks.s3.url').'/', '', $movement->receipt);
                if ($oldFilePath) {
                    Storage::disk('s3')->delete($oldFilePath);
                }
            }
            $env = config('app.env');
            $folder = match ($env) {
                'local' => 'receipts-local',
                'development' => 'receipts-development',
                'production' => 'receipts-production',
                default => 'receipts',
            };

            $path = $request->file('file')->store($folder, 's3');
            $data['receipt'] = Storage::disk('s3')->url($path);

            return $data;
        }
    }

    public function saveObservations($request)
    {
        foreach ($request->movements as $movement) {
            $observationValue = ($movement['observation'] === null || trim($movement['observation']) === '')
                ? null
                : $movement['observation'];

            $this->repository->update($movement['id'], ['observation' => $observationValue]);
        }
    }

    public function includeScheduling($scheduling)
    {

        $initialDate = Carbon::now('America/Sao_Paulo');

        $financial = $this->financialRepository->getReports(Auth::user()->enterprise_id);

        $month = $initialDate->month;
        $year = $initialDate->year;

        $exists = $financial->where('month', $month)->where('year', $year)->isNotEmpty();
        if ($exists) {
            throw new \Exception('Nos períodos de movimentação mencionado, contém período em que os relatórios ja foram entregues');
        }

        $data = [
            'type' => $scheduling['type'],
            'value' => $scheduling['value'],
            'date_movement' => Carbon::now('America/Sao_Paulo')->format('Y-m-d'),
            'description' => $scheduling['description'],
            'receipt' => $scheduling['receipt'],
            'category_id' => $scheduling['category_id'],
            'account_id' => $scheduling['account_id'],
            'member_id' => $scheduling['type'] !== 'entrada' ? null : $scheduling['member_id'],
            'enterprise_id' => $scheduling['enterprise_id'],
        ];

        $movement = $this->repository->create($data);

        if ($movement) {
            return $this->updateBalanceAccount($scheduling['account_id']);
        }

        return null;
    }

    public function calculateValueAccount($movements)
    {
        $value = 0;

        foreach ($movements as $movement) {
            if ($movement->type === 'entrada') {
                $value += $movement->value;
            } elseif ($movement->type === 'saída') {
                $value -= $movement->value;
            } else {
                $category = $this->categoryRepository->findById($movement->category_id);
                if ($category->type === 'entrada') {
                    $value += $movement->value;
                } else {
                    $value -= $movement->value;
                }
            }
        }

        return $value;
    }

    public function updateBalanceAccount($accountId)
    {
        $movements = $this->repository->getAllByAccount($accountId);
        $newValueAccount = $this->calculateValueAccount($movements);

        return $this->accountRepository->updateBalance($accountId, $newValueAccount);
    }

    public function getDashboardDetailsMovement($enterpriseId, $year)
    {
        $movements = $this->repository->getDashboardDetailsMovement($enterpriseId, $year);
        $yearsMovements = $this->repository->getDashboardYearsMovement($enterpriseId);
        $financialPeriods = $this->financialRepository->getAllByEnterprise($enterpriseId);

        $financialPeriodsArray = $financialPeriods->all();

        $allowedPeriods = array_flip(array_map(
            fn ($fp) => sprintf('%04d/%02d', $fp->year, $fp->month),
            $financialPeriodsArray
        ));

        $results = [
            'amount' => [],
            'quantity' => [],
        ];

        foreach ($movements as $movement) {
            if (isset($movement->category) && $movement->category->name === 'Transferência') {
                continue;
            }

            $period = Carbon::parse($movement->date_movement)->format('Y/m');

            if (! isset($allowedPeriods[$period])) {
                continue;
            }

            if (! isset($results['amount'][$period])) {
                $results['amount'][$period] = [
                    'period' => $period,
                    'entry_value' => (float) 0,
                    'out_value' => (float) 0,
                ];
                $results['quantity'][$period] = [
                    'period' => $period,
                    'entry_quantity' => 0,
                    'out_quantity' => 0,
                ];
            }

            $val = (float) $movement->value;

            switch (strtolower($movement->type)) {
                case 'entrada':
                    $results['amount'][$period]['entry_value'] += $val;
                    $results['quantity'][$period]['entry_quantity']++;
                    break;
                case 'saída':
                case 'saida':
                    $results['amount'][$period]['out_value'] += $val;
                    $results['quantity'][$period]['out_quantity']++;
                    break;
            }
        }

        $sortByPeriod = fn ($a, $b) => $a['period'] <=> $b['period'];

        $amountResults = array_values($results['amount']);
        $quantityResults = array_values($results['quantity']);

        usort($amountResults, $sortByPeriod);
        usort($quantityResults, $sortByPeriod);

        return [
            'amount_registers' => $amountResults,
            'quantity_registers' => $quantityResults,
            'list_years' => $yearsMovements,
        ];
    }
}
