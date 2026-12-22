<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ShippingAddress;
use App\Services\DeliveryFeeCalculator;
use App\Services\GoogleMapsService;
use App\Services\LiveBranchException;
use App\Services\LiveBranchFinder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Google Maps API Controller
 *
 * Controller สำหรับจัดการ Google Maps API ทั้งหมด
 * รองรับ geocoding, directions, distance matrix, places search
 *
 * @version 1.0
 */
class GoogleMapsController extends Controller
{
    /**
     * Constructor
     */
    public function __construct(
        protected GoogleMapsService $mapsService
    ) {}

    /**
     * Reverse Geocode: แปลงพิกัด GPS → ที่อยู่
     *
     * POST /api/v1/maps/reverse-geocode
     */
    public function reverseGeocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        try {
            $result = $this->mapsService->reverseGeocode(
                $validated['lat'],
                $validated['lng']
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถแปลงพิกัดเป็นที่อยู่ได้',
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ], 500);
        }
    }

    /**
     * Forward Geocode: แปลงที่อยู่ → พิกัด GPS
     *
     * POST /api/v1/maps/geocode
     */
    public function geocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'address' => 'required|string|max:500',
        ]);

        try {
            $result = $this->mapsService->geocode($validated['address']);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถแปลงที่อยู่เป็นพิกัดได้',
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ], 500);
        }
    }

    /**
     * คำนวณเส้นทางและระยะทาง
     *
     * POST /api/v1/maps/directions
     */
    public function getDirections(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origin' => 'required|array',
            'origin.lat' => 'required|numeric|between:-90,90',
            'origin.lng' => 'required|numeric|between:-180,180',
            'destination' => 'required|array',
            'destination.lat' => 'required|numeric|between:-90,90',
            'destination.lng' => 'required|numeric|between:-180,180',
            'mode' => 'nullable|string|in:driving,walking,bicycling,transit',
        ]);

        try {
            $result = $this->mapsService->getDirections(
                $validated['origin'],
                $validated['destination'],
                $validated['mode'] ?? 'driving'
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถคำนวณเส้นทางได้',
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ], 500);
        }
    }

    /**
     * คำนวณระยะทางหลายจุดพร้อมกัน (Distance Matrix)
     *
     * POST /api/v1/maps/distance-matrix
     */
    public function getDistanceMatrix(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origins' => 'required|array|min:1|max:25',
            'origins.*.lat' => 'required|numeric|between:-90,90',
            'origins.*.lng' => 'required|numeric|between:-180,180',
            'destinations' => 'required|array|min:1|max:25',
            'destinations.*.lat' => 'required|numeric|between:-90,90',
            'destinations.*.lng' => 'required|numeric|between:-180,180',
            'mode' => 'nullable|string|in:driving,walking,bicycling,transit',
        ]);

        try {
            $result = $this->mapsService->getDistanceMatrix(
                $validated['origins'],
                $validated['destinations'],
                $validated['mode'] ?? 'driving'
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถคำนวณระยะทางได้',
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ], 500);
        }
    }

    /**
     * ค้นหาสถานที่ใกล้เคียง
     *
     * POST /api/v1/maps/search-nearby
     */
    public function searchNearby(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'type' => 'required|string|max:50',
            'radius' => 'nullable|integer|min:100|max:50000',
        ]);

        try {
            $result = $this->mapsService->searchNearby(
                $validated['lat'],
                $validated['lng'],
                $validated['type'],
                $validated['radius'] ?? 1000
            );

            return response()->json([
                'success' => true,
                'data' => $result,
                'count' => count($result),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถค้นหาสถานที่ได้',
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ], 500);
        }
    }

    /**
     * สาขาแบรนด์ที่ใกล้จุดส่งที่สุดและเปิดอยู่ตอนนี้ (เช็คสดจาก Google ไม่บันทึกผล)
     *
     * POST /api/v1/maps/live-branches
     * ส่ง shipping_address_id (ที่อยู่จัดส่งของตัวเอง) หรือ lat + lng
     */
    public function liveBranches(Request $request, LiveBranchFinder $finder): JsonResponse
    {
        $validated = $request->validate([
            'brand' => ['required', 'string', Rule::in(array_keys(LiveBranchFinder::BRANDS))],
            'shipping_address_id' => 'nullable|integer',
            'lat' => 'required_without:shipping_address_id|nullable|numeric|between:-90,90',
            'lng' => 'required_without:shipping_address_id|nullable|numeric|between:-180,180',
            'radius_km' => 'nullable|numeric|min:1|max:50',
        ], [
            'brand.*' => 'ยังไม่รองรับแบรนด์นี้',
            'lat.*' => 'กรุณาเลือกที่อยู่จัดส่งหรือปักหมุดตำแหน่ง',
            'lng.*' => 'กรุณาเลือกที่อยู่จัดส่งหรือปักหมุดตำแหน่ง',
            'radius_km.*' => 'รัศมีค้นหาต้องอยู่ระหว่าง 1-50 กม.',
        ]);

        $lat = $validated['lat'] ?? null;
        $lng = $validated['lng'] ?? null;

        // ที่อยู่จัดส่งมาก่อน GPS (ลูกค้าอาจสั่งให้คนอื่น) และต้องเป็นของผู้เรียกเท่านั้น
        if (! empty($validated['shipping_address_id'])) {
            $address = ShippingAddress::where('user_id', $request->user()->id)->find($validated['shipping_address_id']);
            if ($address === null) {
                return response()->json(['success' => false, 'message' => 'ไม่พบที่อยู่จัดส่งนี้'], 404);
            }
            $lat = $address->latitude;
            $lng = $address->longitude;
        }

        if (! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            return response()->json(['success' => false, 'message' => 'กรุณาปักหมุดตำแหน่งจัดส่งก่อน'], 422);
        }

        try {
            $result = $finder->find($validated['brand'], (float) $lat, (float) $lng, (float) ($validated['radius_km'] ?? 15));
        } catch (LiveBranchException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getCode());
        }

        return response()->json([
            'success' => true,
            'data' => $result,
            'message' => $result['nearest_open'] ? 'พบสาขาที่เปิดอยู่ใกล้จุดส่ง' : 'ไม่พบสาขาที่ยืนยันได้ว่าเปิดอยู่ในระยะนี้',
        ]);
    }

    /**
     * ดูรายละเอียดสถานที่จาก Place ID
     *
     * GET /api/v1/maps/place/{placeId}
     */
    public function getPlaceDetails(string $placeId): JsonResponse
    {
        try {
            $result = $this->mapsService->getPlaceDetails($placeId);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลสถานที่ได้',
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ], 500);
        }
    }

    /**
     * ตรวจสอบสถานะ Google Maps API
     *
     * GET /api/v1/maps/status
     */
    public function getStatus(): JsonResponse
    {
        try {
            $capabilities = $this->mapsService->checkApiCapabilities();

            return response()->json([
                'success' => true,
                'data' => $capabilities,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถตรวจสอบสถานะได้',
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ], 500);
        }
    }
}
