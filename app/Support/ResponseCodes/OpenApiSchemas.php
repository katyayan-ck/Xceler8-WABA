<?php

namespace App\Support\ResponseCodes;

/**
 * Shared OpenAPI schemas for the project response format (DEC-097 / DEC-098; spec the project API response format),
 * so annotations reference one definition instead of pasting the envelope (DEC-106):
 *
 *   @OA\Response(response=200, description="…", @OA\JsonContent(ref="#/components/schemas/ApiEnvelope"))
 *   @OA\Response(response=404, description="…", @OA\JsonContent(ref="#/components/schemas/ApiError"))
 *
 * Built at run time by ApiResponse (success) and ApiExceptionRenderer (errors); this class holds annotations only.
 *
 * @OA\Schema(
 *     schema="ApiIssue",
 *     type="object",
 *     description="One entry of errors[] / warnings[]",
 *
 *     @OA\Property(property="field", type="string", nullable=true, example="mobile"),
 *     @OA\Property(property="code", type="string", example="VALIDATION_FAILED"),
 *     @OA\Property(property="message", type="string", example="The mobile field is required.")
 * )
 *
 * @OA\Schema(
 *     schema="ApiEnvelope",
 *     type="object",
 *     description="Every api/* answer (success). data is always an object; a list is data.items (paginated lists add meta.pagination); empty data / meta are {}.",
 *     required={"api", "method", "api_version", "http_response_code", "status", "project_response_code", "project_response_key", "project_response_message", "data", "errors", "warnings", "meta", "request_id", "timestamp", "time_taken", "sync_timestamp"},
 *
 *     @OA\Property(property="api", type="string", example="auth/me"),
 *     @OA\Property(property="method", type="string", example="get"),
 *     @OA\Property(property="api_version", type="string", example="v1"),
 *     @OA\Property(property="http_response_code", type="integer", example=200),
 *     @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
 *     @OA\Property(property="project_response_code", type="integer", example=2002101, description="MMPPAAR"),
 *     @OA\Property(property="project_response_key", type="string", example="IAM.AUTH.VW.SUCCESS"),
 *     @OA\Property(property="project_response_message", type="string", example="Done"),
 *     @OA\Property(property="data", type="object"),
 *     @OA\Property(property="errors", type="array", @OA\Items(ref="#/components/schemas/ApiIssue")),
 *     @OA\Property(property="warnings", type="array", @OA\Items(ref="#/components/schemas/ApiIssue")),
 *     @OA\Property(property="meta", type="object"),
 *     @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
 *     @OA\Property(property="timestamp", type="string", format="date-time"),
 *     @OA\Property(property="time_taken", type="integer", example=42, description="milliseconds"),
 *     @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null)
 * )
 *
 * @OA\Schema(
 *     schema="ApiError",
 *     description="Every api/* failure: the same envelope with status Failed, an empty data object and the reasons in errors[]",
 *     allOf={
 *         @OA\Schema(ref="#/components/schemas/ApiEnvelope"),
 *         @OA\Schema(
 *
 *             @OA\Property(property="status", type="string", example="Failed"),
 *             @OA\Property(property="http_response_code", type="integer", example=404),
 *             @OA\Property(property="data", type="object", example={})
 *         )
 *     }
 * )
 */
final class OpenApiSchemas {}
