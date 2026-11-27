/**
 * An error response from one of the site's API endpoints, which reply with a body shaped like
 * { "error": { "message": "...", "code": -1 } }.
 */
export class ApiError extends Error
{
    private readonly m_httpStatus : number;
    private readonly m_errorCode : number;


    public constructor(message : string, httpStatus : number, errorCode : number)
    {
        super(message);
        this.name = "ApiError";
        this.m_httpStatus = httpStatus;
        this.m_errorCode = errorCode;
    }


    // Accessors
    public getHttpStatus() : number { return this.m_httpStatus; }
    public getErrorCode() : number { return this.m_errorCode; }
}
