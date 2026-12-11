-- Asking the manager for a pay-at-hotel guarantee gives them time to answer: the hold now lasts at least 15 more minutes from the request.
-- Before, the 10-minute walk-in hold kept running and could end while the manager was still deciding.
-- Re-runnable: every object uses CREATE OR ALTER.

-- Flag a hold as waiting for a manager's pay-at-hotel guarantee, and keep the hold alive for at least 15 more minutes.
CREATE OR ALTER PROCEDURE dbo.usp_reservation_flagGuaranteeRequested
  @reservation_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  DECLARE @until DATETIME2(0) = DATEADD(MINUTE, 15, DATETRUNC(SECOND, SYSUTCDATETIME()));
  UPDATE dbo.reservation
     SET guarantee_requested = 1,
         hold_expires_at = IIF(hold_expires_at < @until, @until, hold_expires_at)
   WHERE reservation_id = @reservation_id;
END;
GO
