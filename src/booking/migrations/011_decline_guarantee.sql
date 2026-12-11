-- A manager can say no to a pay-at-hotel request. The hold carries on and the request flag is cleared.
-- Re-runnable: every object uses CREATE OR ALTER.

-- Clear the "waiting for a manager's pay-at-hotel guarantee" flag on a hold.
CREATE OR ALTER PROCEDURE dbo.usp_reservation_clearGuaranteeRequested
  @reservation_id NCHAR(36)
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE dbo.reservation SET guarantee_requested = 0 WHERE reservation_id = @reservation_id;
END;
GO
