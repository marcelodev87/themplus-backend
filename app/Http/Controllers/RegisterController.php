<?php

namespace App\Http\Controllers;

use App\Helpers\EnterpriseHelper;
use App\Helpers\NotificationsHelper;
use App\Repositories\RegisterRepository;
use App\Repositories\UserRepository;
use App\Rules\RegisterRule;
use App\Services\RegisterTextService;
use App\Support\ApiError;
use App\Support\Pagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RegisterController
{
    private $repository;

    private $userRepository;

    private $rule;

    private $texts;

    public function __construct(RegisterRepository $repository, RegisterRule $rule, UserRepository $userRepository, RegisterTextService $texts)
    {
        $this->repository = $repository;
        $this->rule = $rule;
        $this->userRepository = $userRepository;
        $this->texts = $texts;
    }

    public function show($id)
    {
        try {
            $this->rule->show($id);
            $register = $this->repository->findById($id);

            return response()->json([
                'register' => $this->texts->treatTextRegister($register),
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar todas os registros: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }

    public function index(Request $request, $period)
    {
        try {
            $enterpriseId = $request->user()->view_enterprise_id;
            $registers = $this->repository->getAllByEnterprise($enterpriseId, $period, Pagination::perPage($request));
            $filledData = EnterpriseHelper::filledData($enterpriseId);
            $notifications = NotificationsHelper::getNoRead($request->user()->id);

            $response = [
                'registers' => $this->texts->treatRegister($registers),
                'notifications' => $notifications,
                'filled_data' => $filledData,
            ];

            // Só presente quando o cliente pediu paginação (?per_page=)
            if ($registers instanceof LengthAwarePaginator) {
                $response['meta'] = Pagination::meta($registers);
            }

            return response()->json($response, 200);
        } catch (\Exception $e) {
            Log::error('Erro ao buscar todas os registros: '.$e->getMessage());

            return response()->json(['message' => ApiError::message($e)], 500);
        }
    }
}
