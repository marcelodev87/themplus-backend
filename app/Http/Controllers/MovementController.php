<?php

namespace App\Http\Controllers;

use App\Exports\MovementExport;
use App\Helpers\EnterpriseHelper;
use App\Helpers\MovementHelper;
use App\Helpers\NotificationsHelper;
use App\Helpers\RegisterHelper;
use App\Http\Resources\AccountResource;
use App\Http\Resources\AccountSelect;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\CategorySelect;
use App\Repositories\AccountRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\EnterpriseRepository;
use App\Repositories\FinancialRepository;
use App\Repositories\MovementAnalyzeRepository;
use App\Repositories\MovementRepository;
use App\Rules\MovementRule;
use App\Services\MovementService;
use App\Support\ApiError;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class MovementController
{
    private $service;

    private $repository;

    private $categoryRepository;

    private $accountRepository;

    private $enterpriseRepository;

    private $financialRepository;

    private $movementAnalyzeRepository;

    private $rule;

    public function __construct(
        MovementService $service,
        MovementRepository $repository,
        AccountRepository $accountRepository,
        CategoryRepository $categoryRepository,
        EnterpriseRepository $enterpriseRepository,
        FinancialRepository $financialRepository,
        MovementAnalyzeRepository $movementAnalyzeRepository,
        MovementRule $rule
    ) {
        $this->service = $service;
        $this->repository = $repository;
        $this->categoryRepository = $categoryRepository;
        $this->accountRepository = $accountRepository;
        $this->enterpriseRepository = $enterpriseRepository;
        $this->financialRepository = $financialRepository;
        $this->movementAnalyzeRepository = $movementAnalyzeRepository;
        $this->rule = $rule;
    }

    public function index(Request $request, $date)
    {
        try {
            $enterpriseId = $request->user()->view_enterprise_id;

            $movements = $this->repository->getAllByEnterpriseWithRelationsByDate($enterpriseId, $date);
            $months_years = $this->repository->getMonthYears($enterpriseId);
            $filledData = EnterpriseHelper::filledData($enterpriseId);
            $closedMonths = $this->repository->getClosedMonths($enterpriseId);
            $categories = $this->categoryRepository->getAllByEnterpriseWithDefaults($enterpriseId);
            $accounts = $this->accountRepository->getAllByEnterprise($enterpriseId);
            $notifications = NotificationsHelper::getNoRead($request->user()->id);
            $movements_analyze = $this->movementAnalyzeRepository->countByEnterprise($enterpriseId);

            return response()->json([
                'movements' => $movements,
                'filled_data' => $filledData,
                'months_years' => $months_years,
                'categories' => CategorySelect::collection($categories),
                'accounts' => AccountSelect::collection($accounts),
                'notifications' => $notifications,
                'closed_months' => $closedMonths,
                'movements_analyze' => $movements_analyze,
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar todas as movimentações: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function indexMovementMember(Request $request)
    {
        try {
            $enterpriseId = $request->user()->view_enterprise_id;

            $movements = $this->repository->getAllByEnterpriseWithRelationsByDate($enterpriseId);

            if ($request->filled('member')) {
                $movements = $movements->where('member_id', $request->member);
            }

            if ($request->filled('category')) {
                $movements = $movements->where('category_id', $request->category);
            }
            if ($request->filled('account')) {
                $movements = $movements->where('account_id', $request->account);
            }

            if ($request->filled('type')) {
                $movements = $movements->where('type', $request->type === 'entrada' ? 'entrada' : 'saída');
            }

            if ($request->filled('period')) {
                $monthYear = $request->period;
                $parts = explode('-', $monthYear);

                if (count($parts) === 2) {
                    [$month, $year] = $parts;

                    $movements = $movements->filter(function ($item) use ($month, $year) {
                        $itemMonth = date('m', strtotime($item->date_movement));
                        $itemYear = date('Y', strtotime($item->date_movement));

                        return $itemMonth == $month && $itemYear == $year;
                    });
                }
            }

            $movements = $movements->sortByDesc('date_movement')->values();
            $months_years = $this->repository->getMonthYears($enterpriseId);
            $total = $this->repository->getTotalMovementByMember($request->member);
            $categories = $this->categoryRepository->getAllByEnterpriseWithDefaults($enterpriseId);
            $accounts = $this->accountRepository->getAllByEnterprise($enterpriseId);

            return response()->json([
                'movements' => $movements->values()->toArray(),
                'months_years' => $months_years,
                'total' => $total,
                'categories' => CategorySelect::collection($categories),
                'accounts' => AccountSelect::collection($accounts),
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar todas as movimentações do membro: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function filterMovements(Request $request, $date)
    {
        try {
            $enterpriseId = $request->user()->view_enterprise_id;

            $movements = $this->repository->getAllByEnterpriseWithRelationsWithParamsByDate($request, $date);
            $months_years = $this->repository->getMonthYears($enterpriseId);
            $closedMonths = $this->repository->getClosedMonths($enterpriseId);
            $categories = $this->categoryRepository->getAllByEnterpriseWithDefaults($enterpriseId);
            $accounts = $this->accountRepository->getAllByEnterprise($enterpriseId);

            return response()->json([
                'movements' => $movements,
                'months_years' => $months_years,
                'categories' => CategorySelect::collection($categories),
                'accounts' => AccountSelect::collection($accounts),
                'closed_months' => $closedMonths,
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar movimentações com base nos filtros: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function exportExcel(Request $request, $date)
    {
        $out = filter_var($request->query('out'), FILTER_VALIDATE_BOOLEAN);
        $entry = filter_var($request->query('entry'), FILTER_VALIDATE_BOOLEAN);
        $categoryId = ($request->query('category') === 'null') ? null : $request->query('category');
        $account = $request->query('account') && $request->query('account') !== 'null'
            ? $request->query('account')
            : null;
        $enterpriseId = $request->query('enterprise') && $request->query('enterprise') !== 'null'
            ? $request->query('enterprise')
            : $request->user()->view_enterprise_id;
        $start = $request->filled('start') ? $request->query('start') : null;
        $end = $request->filled('end') ? $request->query('end') : null;

        $movements = $this->repository->export($out, $entry, $date, $categoryId, $enterpriseId, $account, $start, $end);

        $dateTime = now()->format('Ymd_His');
        $fileName = "movements_{$enterpriseId}_{$dateTime}.xlsx";

        return (new MovementExport($movements))->download($fileName);
    }

    public function exportPDF(Request $request, $date)
    {
        $out = filter_var($request->query('out'), FILTER_VALIDATE_BOOLEAN);
        $entry = filter_var($request->query('entry'), FILTER_VALIDATE_BOOLEAN);
        $categoryId = ($request->query('category') === 'null') ? null : $request->query('category');
        $enterpriseId = $request->user()->view_enterprise_id;
        $start = $request->filled('start') ? $request->query('start') : null;
        $end = $request->filled('end') ? $request->query('end') : null;

        $movements = $this->repository->export($out, $entry, $date, $categoryId, $enterpriseId, null, $start, $end);
        $movements = collect($movements)->sortByDesc('date_movement');

        $pdf = PDF::loadView('movements.pdf', [
            'movements' => $movements,
            'date' => $date,
        ]);

        return $pdf->download('movements.pdf');
    }

    public function downloadFile($file)
    {
        $filePath = storage_path("app/private/receipts/{$file}");

        if (! file_exists($filePath)) {
            throw new \Exception('Não existe este arquivo');
        }

        return response()->download($filePath, $file);
    }

    public function insertExample()
    {
        $filePath = storage_path('app/public/exports/movements_example.xlsx');

        if (! file_exists($filePath)) {
            abort(404);
        }

        return response()->download($filePath);
    }

    public function insert(Request $request)
    {
        try {
            DB::beginTransaction();

            $movements = $this->service->insert($request);

            if ($movements) {
                DB::commit();

                $enterpriseId = $request->user()->enterprise_id;
                $now = now()->setTimezone('America/Sao_Paulo');
                $currentDate = $now->format('m-Y');

                $movements = $this->repository->getAllByEnterpriseWithRelationsByDate($enterpriseId, $currentDate);
                $months_years = $this->repository->getMonthYears($enterpriseId);
                $closedMonths = $this->repository->getClosedMonths($enterpriseId);
                $categories = $this->categoryRepository->getAllByEnterpriseWithDefaults($enterpriseId);
                $notifications = NotificationsHelper::getNoRead($request->user()->id);
                $accounts = $this->accountRepository->getAllByEnterprise($enterpriseId);

                return response()->json([
                    'movements' => $movements,
                    'months_years' => $months_years,
                    'categories' => CategorySelect::collection($categories),
                    'accounts' => AccountSelect::collection($accounts),
                    'notifications' => $notifications,
                    'message' => 'Inserção de movimentações em lote realizada com sucesso',
                    'closed_months' => $closedMonths,
                ], 201);
            }

            throw new \Exception('Falha ao criar movimentação');
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Erro ao registrar movimentação: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function getFormInformations(Request $request, $type)
    {
        try {
            $enterpriseId = $request->input('enterpriseId', $request->user()->enterprise_id);

            $categories = $this->categoryRepository->getAllByEnterpriseWithDefaultsOnlyActive(
                $enterpriseId,
                $type === 'all' ? null : $type
            );
            $accounts = $this->accountRepository->getAllByEnterpriseOnlyActive($enterpriseId);

            return response()->json([
                'categories' => CategoryResource::collection($categories),
                'accounts' => AccountResource::collection($accounts),
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar informações: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            DB::beginTransaction();

            MovementHelper::allowCreateMovement(
                $request->user()->enterprise_id,
                Carbon::createFromFormat('d/m/Y', $request->input('date'))->startOfDay()
            );

            $movements = $this->service->create($request);
            $register = null;
            foreach ($movements as $movement) {
                $movementData = $this->repository->findByIdWithRelations($movement->id);

                $register = RegisterHelper::create(
                    $request->user()->id,
                    $request->user()->enterprise_id,
                    'created',
                    'movement',
                    "{$movementData->value}|{$movementData->type}|{$movementData->account->name}|{$movementData->account->account_number}|{$movementData->account->agency_number}|{$movementData->category->name}|{$movementData->date_movement}"
                );
            }

            if ($movements && $register) {
                DB::commit();

                $enterpriseId = $request->user()->enterprise_id;
                $now = now()->setTimezone('America/Sao_Paulo');
                $currentDate = $now->format('m-Y');

                $movements = $this->repository->getAllByEnterpriseWithRelationsByDate($enterpriseId, $currentDate);
                $months_years = $this->repository->getMonthYears($enterpriseId);
                $closedMonths = $this->repository->getClosedMonths($enterpriseId);
                $categories = $this->categoryRepository->getAllByEnterpriseWithDefaults($enterpriseId);
                $accounts = $this->accountRepository->getAllByEnterprise($enterpriseId);

                return response()->json([
                    'movements' => $movements,
                    'message' => 'Movimentação cadastrada com sucesso',
                    'months_years' => $months_years,
                    'categories' => CategorySelect::collection($categories),
                    'accounts' => AccountSelect::collection($accounts),
                    'closed_months' => $closedMonths,
                ], 201);
            }

            throw new \Exception('Falha ao criar movimentação');
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Erro ao registrar movimentação: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function update(Request $request)
    {
        try {
            DB::beginTransaction();

            MovementHelper::allowCreateMovement(
                $request->user()->enterprise_id,
                Carbon::createFromFormat('d-m-Y', $request->input('date'))->startOfDay()
            );

            $movementData = $this->repository->findByIdWithRelations($request->input('id'));
            $movement = $this->service->update($request);

            $register = RegisterHelper::create(
                $request->user()->id,
                $request->user()->enterprise_id,
                'updated',
                'movement',
                "{$movementData->value}|{$movementData->type}|{$movementData->account->name}|{$movementData->account->account_number}|{$movementData->account->agency_number}|{$movementData->category->name}|{$movementData->date_movement}"
            );

            if ($movement && $register) {
                DB::commit();

                $enterpriseId = $request->user()->enterprise_id;
                $now = now()->setTimezone('America/Sao_Paulo');
                $currentDate = $now->format('m-Y');

                $movements = $this->repository->getAllByEnterpriseWithRelationsByDate($enterpriseId, $currentDate);
                $months_years = $this->repository->getMonthYears($enterpriseId);
                $closedMonths = $this->repository->getClosedMonths($enterpriseId);
                $categories = $this->categoryRepository->getAllByEnterpriseWithDefaults($enterpriseId);
                $accounts = $this->accountRepository->getAllByEnterprise($enterpriseId);

                return response()->json([
                    'movements' => $movements,
                    'message' => 'Movimentação atualizada com sucesso',
                    'months_years' => $months_years,
                    'closed_months' => $closedMonths,
                    'categories' => CategorySelect::collection($categories),
                    'accounts' => AccountSelect::collection($accounts),
                ], 200);
            }

            throw new \Exception('Falha ao atualizar movimentação');
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Erro ao atualizar movimentação: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function saveObservations(Request $request)
    {
        try {
            DB::beginTransaction();
            $this->service->saveObservations($request);

            if (count($request->movements) > 0) {
                $movement = $this->repository->findById($request->movements[0]['id']);
                $enterprise = $this->enterpriseRepository->findById($movement->enterprise_id);

                $formattedDate = Carbon::parse($movement->date_movement)->format('m/Y');
                RegisterHelper::create(
                    $request->user()->id,
                    $request->user()->enterprise_id,
                    'observations',
                    'manageMovement',
                    "{$formattedDate}|$enterprise->name|$enterprise->email"
                );
            }

            DB::commit();

            return response()->json([
                'message' => 'Observações salvas com sucesso',
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Erro ao salvar observação: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function indexBonds(Request $request)
    {
        try {
            $enterpriseId = $request->user()->enterprise_id;

            $bonds = $this->enterpriseRepository->getBonds($request->user()->enterprise_id);
            $bonds = $bonds->map(function ($bond) {
                $bond->no_verified = $this->financialRepository->countNoVerified($bond->id);

                return $bond;
            });

            $filledData = EnterpriseHelper::filledData($enterpriseId);

            return response()->json(['bonds' => $bonds, 'filled_data' => $filledData], 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar todas os vínculos: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function destroy(Request $request, string $id)
    {
        try {
            DB::beginTransaction();

            $this->rule->delete($id);

            $movementActual = $this->repository->findById($id);

            if ($movementActual->receipt) {
                $oldFilePath = str_replace(config('filesystems.disks.s3.url').'/', '', $movementActual->receipt);
                Storage::disk('s3')->delete($oldFilePath);
            }

            $movement = $this->repository->delete($id);

            $register = RegisterHelper::create(
                $request->user()->id,
                $request->user()->enterprise_id,
                'deleted',
                'movement',
                "{$movementActual->value}|{$movementActual->type}|{$movementActual->account->name}|{$movementActual->account->account_number}|{$movementActual->account->agency_number}|{$movementActual->category->name}|{$movementActual->date_movement}"
            );

            if ($movement && $register) {
                $this->service->updateBalanceAccount($movementActual->account_id);
                DB::commit();

                return response()->json(['message' => 'Movimentação deletada com sucesso'], 200);
            }

            throw new \Exception('Falha ao deletar movimentação');
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Erro ao deletar movimentação: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }
}
