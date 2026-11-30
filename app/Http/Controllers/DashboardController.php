<?php

namespace App\Http\Controllers;

use App\Helpers\EnterpriseHelper;
use App\Helpers\NotificationsHelper;
use App\Http\Resources\AccountSelect;
use App\Repositories\AccountRepository;
use App\Repositories\DashboardRepository;
use App\Support\ApiError;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DashboardController
{
    private $repository;

    private $accountRepository;

    public function __construct(DashboardRepository $repository, AccountRepository $accountRepository)
    {
        $this->repository = $repository;
        $this->accountRepository = $accountRepository;
    }

    public function index(Request $request)
    {
        try {
            $enterpriseId = $request->user()->view_enterprise_id;

            $dashboard = $this->repository->mountDashboard($enterpriseId, $request);
            $filledData = EnterpriseHelper::filledData($enterpriseId);
            $notifications = NotificationsHelper::getNoRead($request->user()->id);
            $accounts = $this->accountRepository->getAllByEnterprise($enterpriseId);

            return response()->json([
                'months_years' => $dashboard['months_years'],
                'categories_movements_dashboard' => $dashboard['categories_movements_dashboard'],
                'categories_schedules_dashboard' => $dashboard['categories_schedules_dashboard'],
                'categories' => $dashboard['categories'],
                'movements_dashboard' => $dashboard['movements_dashboard'],
                'users_dashboard' => $dashboard['users_dashboard'],
                'schedulings_dashboard' => $dashboard['schedulings_dashboard'],
                'accounts_dashboard' => $dashboard['accounts_dashboard'],
                'general' => $dashboard['general'],
                'notifications' => $notifications,
                'filled_data' => $filledData,
                'accounts' => AccountSelect::collection($accounts),
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar informações para o dashboard: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function export(Request $request)
    {
        try {
            $enterpriseId = $request->user()->view_enterprise_id;

            $dashboard = $this->repository->mountDashboard($enterpriseId, $request, 0);

            $date = $request->input('date');

            if (is_array($date)) {
                $from = Carbon::createFromFormat('Y-m/d', $date['from'])->startOfDay()
                    ->format('d/m/Y');

                $to = Carbon::createFromFormat('Y-m/d', $date['to'])->startOfDay()
                    ->format('d/m/Y');

                $dateFormatted = "{$from} até {$to}";
            } else {
                $dateFormatted = str_replace('-', '/', (string) $date);
            }

            $pdf = PDF::loadView('dashboard.pdf', [
                'months_years' => $dashboard['months_years'],
                'categories_movements_dashboard' => $dashboard['categories_movements_dashboard'],
                'categories_schedules_dashboard' => $dashboard['categories_schedules_dashboard'],
                'categories' => $dashboard['categories'],
                'movements_dashboard' => $dashboard['movements_dashboard'],
                'users_dashboard' => $dashboard['users_dashboard'],
                'schedulings_dashboard' => $dashboard['schedulings_dashboard'],
                'accounts_dashboard' => $dashboard['accounts_dashboard'],
                'general' => $dashboard['general'],
                'date' => $dateFormatted,
            ]);

            return $pdf->download('dashboard.pdf');
        } catch (\Exception $e) {
            Log::error('Erro ao gerar PDF do dashboard: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }
}
