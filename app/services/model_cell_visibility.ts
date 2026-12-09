import ModelCell from '#models/model_cell'

/**
 * Cell yang boleh dihitung di dashboard auditor untuk satu model.
 *
 * Model yang sudah punya penugasan cell hanya menghitung cell aktif; cell
 * yang disembunyikan tidak menyumbang sampel/defect sama sekali. Model tanpa
 * penugasan tidak dibatasi (perilaku lama / fallback data).
 */
export default class ModelCellVisibility {
  static async forModel(modelId: number | null): Promise<number[] | null> {
    if (!modelId) {
      return null
    }

    const assignments = await ModelCell.query().where('model_id', modelId).select(['cell_id', 'is_active'])

    if (assignments.length === 0) {
      return null
    }

    return assignments
      .filter((assignment) => Boolean(assignment.isActive))
      .map((assignment) => Number(assignment.cellId))
  }
}
