-- Final version of usp_roomops_setRoomStatus, so every database ends with the same procedure whatever order the files ran in.
-- Two files define it: 006_cleaning_tasks_follow_room_status.sql (tasks follow the room's status) and
-- 008_dirty_room_always_has_cleaning_task.sql (a DIRTY or CLEANING room has exactly one live task, and a task that was
-- started or finished goes back to OPEN when the room is marked dirty). On a fresh install 006 runs before 008, so 008 wins.
-- On a database that had 008 first, 006 would run later and put the older version back. This file runs last in both cases.
-- The body is the one from 008, which does everything 006 does and more. Re-runnable: CREATE OR ALTER.

-- Set a room's readiness and bump its version.
--  DIRTY    : a task someone had started or finished goes back to OPEN (the room is not clean), and a room with no live task gets one.
--  CLEANING : the room's OPEN task goes to IN_PROGRESS under @assignee (a task is made first if the room has none).
-- @task_id is the id for a task made here. The caller holds the room lock, so two callers cannot both make one.
CREATE OR ALTER PROCEDURE dbo.usp_roomops_setRoomStatus
  @room_id   NCHAR(36),
  @readiness NVARCHAR(14),
  @assignee  NCHAR(36),
  @task_id   NCHAR(36) = NULL
AS
BEGIN
  SET NOCOUNT ON;
  UPDATE dbo.room SET readiness = @readiness, version = version + 1 WHERE room_id = @room_id;
  IF @readiness = N'DIRTY'
    UPDATE dbo.cleaning_task SET status = N'OPEN', assignee = NULL, cleaned_at = NULL WHERE room_id = @room_id AND status IN (N'IN_PROGRESS', N'CLEANED');
  IF @readiness IN (N'DIRTY', N'CLEANING')
     AND NOT EXISTS (SELECT 1 FROM dbo.cleaning_task WHERE room_id = @room_id AND status IN (N'OPEN', N'IN_PROGRESS', N'CLEANED'))
    INSERT INTO dbo.cleaning_task (task_id, room_id, assignee, status, created_at)
    VALUES (COALESCE(@task_id, LOWER(CONVERT(NCHAR(36), NEWID()))), @room_id, NULL, N'OPEN', DATETRUNC(SECOND, SYSUTCDATETIME()));
  IF @readiness = N'CLEANING'
    UPDATE dbo.cleaning_task SET status = N'IN_PROGRESS', assignee = @assignee WHERE room_id = @room_id AND status = N'OPEN';
END;
GO
