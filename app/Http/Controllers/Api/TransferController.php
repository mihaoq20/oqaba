<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TransferRequest;
use App\Models\User;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class TransferController extends Controller
{
    public function store(TransferRequest $request, TransferService $service): JsonResponse
    {
        $from = $request->user();
        $to = User::find((int) $request->input('to_user_id'));
        $amount = (string) $request->input('amount');
        $reference = (string) $request->input('reference');

        try {
            $result = $service->transfer($from, $to, $amount, $reference);

            return response()->json([
                'success' => true,
                'data' => $result,
            ], 201);
        } catch (InsufficientFundsException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (WalletException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Could not complete transfer.'], 500);
        }
    }
}